<?php

namespace App\Support;

use App\Enums\ModeConfirmation;
use App\Enums\StatutRendezVous;
use App\Exceptions\AucunChangement;
use App\Exceptions\CalendrierOccupe;
use App\Exceptions\Chevauchement;
use App\Exceptions\CreneauPris;
use App\Exceptions\HorsRegles;
use App\Exceptions\PlafondAtteint;
use App\Exceptions\RendezVousChange;
use App\Exceptions\RendezVousNonModifiable;
use App\Exceptions\SuppressionEnCours;
use App\Exceptions\TransitionInterdite;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * La seule porte pour créer un rendez-vous ou changer son statut (modélisation § 3). Elle refuse les transitions non
 * prévues (TRANSITIONS), écrit le journal du rendez-vous (`appointment_events`) et, pour ce qui touche un créneau,
 * travaille SOUS VERROU MySQL (`GET_LOCK`) : deux réservations visant le même moment, une seule passe (critère 10).
 *
 * ⚠️ Ne jamais appeler ces méthodes À L'INTÉRIEUR d'une autre transaction : le verrou serait relâché avant que la
 * transaction extérieure ne valide (revue Pat, étape 3, H1).
 *
 * Côté client : réserver, modifier, annuler (48 h), répondre à une proposition. Côté garage (étape 4) : réserver pour
 * un client, accepter, refuser, modifier en appliquant ou en proposant (D14), annuler, terminer, absent. Les règles
 * d'horaire du garage sont souples, avec alerte (décision du créateur, 2026-11-17) : CalculCreneaux::controleGarage.
 */
final class TransitionRendezVous
{
    /** Un changement par le garage de ces champs est annoncé au client (pas les notes internes). */
    private const CHAMPS_VUS_PAR_LE_CLIENT = ['starts_at', 'ends_at', 'service_id', 'vehicle_id', 'address_line', 'city', 'postal_code', 'travel_fee_cents', 'price_cents', 'price_type'];

    /** Statut de départ → statuts d'arrivée permis (diagramme de la modélisation § 3). */
    private const TRANSITIONS = [
        'en_attente' => ['en_attente', 'confirme', 'refuse', 'proposition', 'annule'],
        'confirme' => ['confirme', 'en_attente', 'proposition', 'annule', 'termine', 'absent'],
        'proposition' => ['proposition', 'confirme', 'en_attente', 'annule'],
    ];

    // ------------------------------------------------------------------------------------------------ client

    /**
     * Réservation par le client (ou, avec $auteur, par le garage aux règles du garage, durée du service).
     *
     * @param  array{address_line: string, city: string, postal_code: string}  $adresse
     */
    public static function reserver(Client $client, Service $service, ?Vehicle $vehicule, array $adresse, Carbon $debut, ?string $notes, ?User $auteur = null): Appointment
    {
        if ($auteur) {
            return self::reserverParGarage($auteur, $client, $service, $vehicule, $adresse, $debut, $service->duration_minutes, null, $notes, null, false);
        }

        self::verifierVehicule($vehicule, $client);

        return self::annoncer(fn (Appointment $r) => $r->status === StatutRendezVous::Confirme ? 'reserve_confirme' : 'reserve_en_attente', self::sousVerrou(function () use ($client, $service, $vehicule, $adresse, $debut, $notes) {
            self::verifierSansSuppression($client, false);
            // Relu sous verrou : actif, durée et prix tels qu'ils sont à l'instant d'écrire (revue Pat, H4).
            $service = Service::query()->findOrFail($service->getKey());

            // Plafond de rendez-vous à venir (décision du créateur, 2026-11-17) : compté SOUS VERROU, deux onglets
            // ne le dépassent pas. Le garage n'y est pas soumis.
            if ($client->plafondAtteint()) {
                throw new PlafondAtteint;
            }

            if (! $service->is_active || ! CalculCreneaux::estLibre($service, $debut)) {
                throw new CreneauPris;
            }

            $statut = $service->approval_mode === ModeConfirmation::Automatique ? StatutRendezVous::Confirme : StatutRendezVous::EnAttente;

            $rdv = new Appointment;
            $rdv->forceFill(self::copiesDuService($service, $debut) + self::copiesDeLAdresse($adresse) + [
                'vehicle_id' => $vehicule?->id,
                'client_id' => $client->id,
                'status' => $statut,
                'client_notes' => $notes,
                'source' => 'client',
            ])->save();

            self::consigner($rdv, null, 'cree', null, $statut);
            $client->noterActivite();

            return $rdv;
        }));
    }

    /**
     * Modification par le client, plus de 48 h avant (D8) : le rendez-vous REPASSE EN ATTENTE quel que soit le
     * service (D7) et le garage le revoit.
     *
     * @param  array{address_line: string, city: string, postal_code: string}  $adresse
     */
    public static function modifierParClient(Appointment $rdv, Service $service, ?Vehicle $vehicule, array $adresse, Carbon $debut, ?string $notes): Appointment
    {
        self::verifierVehicule($vehicule, $rdv->client);

        return self::annoncer('modifie_par_client', self::sousVerrou(function () use ($rdv, $service, $vehicule, $adresse, $debut, $notes) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            $service = Service::query()->findOrFail($service->getKey());

            if (! $rdv->modifiableParLeClient()) {
                throw new RendezVousNonModifiable;
            }

            // Les montants restent FIGÉS (§ 2.3), corrections du garage comprises : on ne reprend le tarif du jour
            // que si le client change de service, et les frais que si la zone change (revue Pat, D3). Même service :
            // la durée et le temps de route du rendez-vous (peut-être fixés par le garage) servent au contrôle
            // (revue Pat, étape 4, P1).
            $memeService = (int) $rdv->service_id === (int) $service->id;
            $duree = $memeService ? $rdv->dureeMinutes() : $service->duration_minutes;
            $battement = $memeService ? $rdv->buffer_minutes : $service->buffer_minutes;

            if (! $service->is_active || ! CalculCreneaux::estLibre($service, $debut, $rdv, $duree, $battement)) {
                throw new CreneauPris;
            }

            $adresseCopiee = self::copiesDeLAdresse($adresse);
            if ($adresseCopiee['travel_zone'] === $rdv->travel_zone) {
                unset($adresseCopiee['travel_zone'], $adresseCopiee['travel_fee_cents']);
            }

            $avant = $rdv->status;
            $rdv->forceFill(array_merge($memeService ? [] : self::copiesDuService($service, $debut), $adresseCopiee, [
                'service_id' => $service->id,
                'vehicle_id' => $vehicule?->id,
                'starts_at' => $debut->copy(),
                'ends_at' => $debut->copy()->addMinutes($duree),
                'client_notes' => $notes,
            ]));
            $champs = self::champsChanges($rdv);

            if ($champs === []) {
                throw new AucunChangement; // rien ne change : le rendez-vous garde sa confirmation (revue Pat, D5)
            }

            self::autoriser($avant, StatutRendezVous::EnAttente);
            $rdv->forceFill(['status' => StatutRendezVous::EnAttente, 'status_reason' => null])->save();

            self::consigner($rdv, null, 'modifie_par_client', $avant, StatutRendezVous::EnAttente, ['champs' => $champs]);
            $rdv->client->noterActivite();

            return $rdv;
        }));
    }

    public static function annulerParClient(Appointment $rdv): Appointment
    {
        return self::annoncer('annule_par_client', DB::transaction(function () use ($rdv) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());

            if (! $rdv->modifiableParLeClient()) {
                throw new RendezVousNonModifiable;
            }

            $avant = $rdv->status;
            self::autoriser($avant, StatutRendezVous::Annule);
            $rdv->forceFill(['status' => StatutRendezVous::Annule])->save();
            self::consigner($rdv, null, 'annule_par_client', $avant, StatutRendezVous::Annule);
            $rdv->client->noterActivite();

            return $rdv;
        }));
    }

    /** Le client accepte l'autre date proposée par le garage (D14) : le rendez-vous y passe, confirmé. */
    public static function accepterProposition(Appointment $rdv, ?int $attendue = null): Appointment
    {
        return self::annoncer('proposition_acceptee', self::sousVerrou(function () use ($rdv, $attendue) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            $proposition = self::propositionOuverte($rdv, $attendue);

            if ($proposition->starts_at->lte(now())) {
                throw new TransitionInterdite('Cette date proposée est passée : le garage va vous recontacter.');
            }

            // Bloquée par le garage depuis la proposition (revue Pat, étape 4, P5).
            if (BlockedPeriod::query()->where('starts_at', '<', $proposition->ends_at)->where('ends_at', '>', $proposition->starts_at)->exists()) {
                throw new TransitionInterdite('Cette date n\'est plus disponible : le garage va vous recontacter.');
            }

            $avant = $rdv->status;
            self::autoriser($avant, StatutRendezVous::Confirme);
            $ancienDebut = $rdv->starts_at->copy();
            $rdv->forceFill(['starts_at' => $proposition->starts_at->copy(), 'ends_at' => $proposition->ends_at->copy(), 'status' => StatutRendezVous::Confirme])->save();
            $proposition->forceFill(['status' => 'acceptee', 'responded_at' => now()])->save();

            self::consigner($rdv, null, 'proposition_acceptee', $avant, StatutRendezVous::Confirme, ['de' => $ancienDebut->format('Y-m-d H:i'), 'vers' => $rdv->starts_at->format('Y-m-d H:i')]);
            $rdv->client->noterActivite();

            return $rdv;
        }));
    }

    /** Le client refuse l'autre date : il garde sa date d'origine, EN ATTENTE, et le garage le recontacte. */
    public static function refuserProposition(Appointment $rdv, ?int $attendue = null): Appointment
    {
        return self::annoncer('proposition_refusee', self::sousVerrou(function () use ($rdv, $attendue) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            $proposition = self::propositionOuverte($rdv, $attendue);

            $avant = $rdv->status;
            self::autoriser($avant, StatutRendezVous::EnAttente);
            $rdv->forceFill(['status' => StatutRendezVous::EnAttente])->save();
            $proposition->forceFill(['status' => 'refusee', 'responded_at' => now()])->save();

            self::consigner($rdv, null, 'proposition_refusee', $avant, StatutRendezVous::EnAttente);
            $rdv->client->noterActivite();

            return $rdv;
        }));
    }

    // ------------------------------------------------------------------------------------------------ garage

    /**
     * Rendez-vous pris par le garage pour un client : CONFIRMÉ d'emblée (§ 3), sans plafond, ni préavis, ni horizon.
     * Hors des heures, jour fermé, période bloquée, service suspendu : HorsRegles, sauf si $forcer. Jamais par-dessus
     * un autre rendez-vous (Chevauchement).
     *
     * @param  array{address_line: string, city: string, postal_code: string}  $adresse
     * @param  ?int  $fraisCents  null = selon la zone (réglages)
     */
    public static function reserverParGarage(User $auteur, Client $client, Service $service, ?Vehicle $vehicule, array $adresse, Carbon $debut, int $duree, ?int $fraisCents, ?string $notesClient, ?string $notesInternes, bool $forcer): Appointment
    {
        self::verifierVehicule($vehicule, $client);

        return self::annoncer('pris_par_garage', self::sousVerrou(function () use ($auteur, $client, $service, $vehicule, $adresse, $debut, $duree, $fraisCents, $notesClient, $notesInternes, $forcer) {
            self::verifierSansSuppression($client, true);
            $service = Service::query()->findOrFail($service->getKey());
            self::verifierHoraireGarage($service, $debut, $duree, $service->buffer_minutes, null, $forcer);

            $vehiculeAjoute = $vehicule && ! $vehicule->exists;
            if ($vehiculeAjoute) {
                $vehicule->save(); // ajouté par le garage avec le rendez-vous, dans la même transaction
            }

            $adresseCopiee = self::copiesDeLAdresse($adresse);
            if ($fraisCents !== null) {
                $adresseCopiee['travel_fee_cents'] = $fraisCents;
            }

            $rdv = new Appointment;
            // array_merge : la durée SAISIE l'emporte sur celle du service (revue Pat, étape 4, C1).
            $rdv->forceFill(array_merge(self::copiesDuService($service, $debut), $adresseCopiee, [
                'ends_at' => $debut->copy()->addMinutes($duree),
                'vehicle_id' => $vehicule?->id,
                'client_id' => $client->id,
                'status' => StatutRendezVous::Confirme,
                'client_notes' => $notesClient,
                'internal_notes' => $notesInternes,
                'source' => 'garage',
            ]))->save();

            self::consigner($rdv, $auteur, 'cree', null, StatutRendezVous::Confirme, $vehiculeAjoute ? ['vehicule' => ['ajoute']] : null);
            $client->noterActivite();

            return $rdv;
        }));
    }

    /** @param  ?string  $empreinte  la version que le garage a vue (Appointment::empreinte) */
    public static function accepter(Appointment $rdv, User $auteur, ?string $empreinte = null): Appointment
    {
        return self::annoncer('accepte', self::surLeRendezVous($rdv, function (Appointment $rdv) use ($auteur, $empreinte) {
            self::verifierVersion($rdv, $empreinte);

            if ($rdv->status !== StatutRendezVous::EnAttente) {
                throw new TransitionInterdite;
            }

            if ($rdv->starts_at->lte(now())) {
                throw new TransitionInterdite('La date de ce rendez-vous est passée : déplacez-le ou refusez-le.');
            }

            self::changerStatut($rdv, $auteur, 'accepte', StatutRendezVous::Confirme);
        }));
    }

    /** Refus d'un rendez-vous en attente, avec un motif montré au client (et envoyé par courriel à l'étape 6). */
    public static function refuser(Appointment $rdv, User $auteur, string $motif): Appointment
    {
        return self::annoncer('refuse', self::surLeRendezVous($rdv, function (Appointment $rdv) use ($auteur, $motif) {
            if ($rdv->status !== StatutRendezVous::EnAttente) {
                throw new TransitionInterdite;
            }

            self::changerStatut($rdv, $auteur, 'refuse', StatutRendezVous::Refuse, ['status_reason' => $motif]);
        }));
    }

    /** Le garage annule, quel que soit le délai (§ 5 : « toujours ») ; motif montré au client. */
    public static function annulerParGarage(Appointment $rdv, User $auteur, string $motif): Appointment
    {
        return self::annoncer('annule_par_garage', self::surLeRendezVous($rdv, function (Appointment $rdv) use ($auteur, $motif) {
            self::retirerPropositions($rdv);
            self::changerStatut($rdv, $auteur, 'annule_par_garage', StatutRendezVous::Annule, ['status_reason' => $motif]);
        }));
    }

    /**
     * Le garagiste a fait le travail : kilométrage relevé (met à jour le véhicule) et, si la vidange a été faite,
     * le suivi de vidange (cahier M7). Possible à partir du jour du rendez-vous.
     */
    public static function terminer(Appointment $rdv, User $auteur, ?int $kilometrage, bool $vidangeFaite): Appointment
    {
        return self::annoncer('termine', self::surLeRendezVous($rdv, function (Appointment $rdv) use ($auteur, $kilometrage, $vidangeFaite) {
            if ($rdv->status !== StatutRendezVous::Confirme) {
                throw new TransitionInterdite('Seul un rendez-vous confirmé peut être marqué terminé : acceptez-le d\'abord.');
            }

            if ($rdv->starts_at->copy()->startOfDay()->gt(today())) {
                throw new TransitionInterdite('Ce rendez-vous n\'a pas encore eu lieu : il pourra être marqué terminé à partir du '.Format::date($rdv->starts_at).'.');
            }

            $champs = [];
            $vehicule = $rdv->vehicle;

            // Un rendez-vous plus ancien qu'un autre déjà terminé ne fait pas reculer le véhicule (revue Pat, P11) :
            // son relevé reste sur le rendez-vous seulement.
            if ($vehicule && $kilometrage !== null && $rdv->estLeDernierRelevePossible()) {
                $vehicule->forceFill(['mileage' => $kilometrage]);
                $champs[] = 'kilometrage';
            }

            if ($vehicule && $vidangeFaite && ($vehicule->oil_last_change_date === null || $vehicule->oil_last_change_date->lte($rdv->starts_at->copy()->startOfDay()))) {
                $vehicule->forceFill(['oil_last_change_date' => $rdv->starts_at->toDateString(), 'oil_last_change_km' => $kilometrage ?? $vehicule->mileage]);
                $champs[] = 'vidange';
            }

            $vehicule?->save();
            self::changerStatut($rdv, $auteur, 'termine', StatutRendezVous::Termine, ['mileage_at_service' => $kilometrage], $champs === [] ? null : ['vehicule' => $champs]);
            $rdv->client?->noterActivite(); // terminé = activité du client (modélisation § 2.5)
        }));
    }

    public static function marquerAbsent(Appointment $rdv, User $auteur): Appointment
    {
        return self::surLeRendezVous($rdv, function (Appointment $rdv) use ($auteur) {
            if ($rdv->status !== StatutRendezVous::Confirme) {
                throw new TransitionInterdite('Seul un rendez-vous confirmé peut être marqué « absent ».');
            }

            if ($rdv->starts_at->gt(now())) {
                throw new TransitionInterdite('Ce rendez-vous n\'a pas encore commencé : impossible de marquer le client absent.');
            }

            self::changerStatut($rdv, $auteur, 'absent', StatutRendezVous::Absent);
        });
    }

    /**
     * Modification par le garage (cahier M7). Si la date ou l'heure change, le garage choisit (D14) :
     *  - « appliquer » : le rendez-vous y passe et devient CONFIRMÉ (le garage a fixé l'heure lui-même) ;
     *  - « proposer » : le reste est appliqué, la nouvelle heure devient une PROPOSITION ; les deux créneaux restent
     *    retenus jusqu'à la réponse du client.
     * Sans changement d'heure, le statut ne bouge pas. Montants figés sauf si le service change (alors tarif du jour) ;
     * frais : la valeur donnée, ou selon la zone si $v['frais'] est null.
     *
     * @param  array{service: Service, vehicule: ?Vehicle, adresse: array{address_line: string, city: string, postal_code: string}, debut: Carbon, duree: int, frais: ?int, notes_internes: ?string, message: ?string}  $v
     */
    public static function modifierParGarage(Appointment $rdv, User $auteur, array $v, string $mode, bool $forcer, ?string $empreinte = null): Appointment
    {
        self::verifierVehicule($v['vehicule'], $rdv->client);

        $evenement = null;

        return self::annoncer(function () use (&$evenement) {
            return $evenement;
        }, self::sousVerrou(function () use ($rdv, $auteur, $v, $mode, $forcer, $empreinte, &$evenement) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            $service = Service::query()->findOrFail($v['service']->getKey());
            self::verifierVersion($rdv, $empreinte);

            if (! $rdv->status->retientUnCreneau()) {
                throw new TransitionInterdite;
            }

            $debut = $v['debut']->copy()->second(0);
            $heureChangee = ! $debut->equalTo($rdv->starts_at);
            $proposer = $heureChangee && $mode === 'proposer';
            $memeService = (int) $rdv->service_id === (int) $service->id;
            $battement = $memeService ? $rdv->buffer_minutes : $service->buffer_minutes;

            if ($heureChangee && $debut->lte(now())) {
                throw new TransitionInterdite('Choisissez une heure à venir.');
            }

            // Proposer à quelqu'un qui ne peut pas répondre en ligne retiendrait deux créneaux pour rien (revue Pat, P6).
            if ($proposer && ! $rdv->client?->peutRepondreEnLigne()) {
                throw new TransitionInterdite('Ce client n\'a pas de compte actif : il ne peut pas répondre en ligne. Appliquez le changement et prévenez-le par téléphone.');
            }

            // Une autre date attend la réponse du client : sa durée est celle du moment de la proposition.
            if (! $heureChangee && $rdv->status === StatutRendezVous::Proposition && ($v['duree'] !== $rdv->dureeMinutes() || $battement !== $rdv->buffer_minutes)) {
                throw new TransitionInterdite('Une autre date attend la réponse du client : changez la durée ou le service en même temps qu\'une nouvelle heure, ou attendez sa réponse.');
            }

            // Le créneau actuel, avec sa nouvelle durée, ne doit rien chevaucher ; la nouvelle heure non plus.
            if ($proposer) {
                self::verifierHoraireGarage($service, $rdv->starts_at, $v['duree'], $battement, $rdv, true);
            }
            if ($heureChangee || $v['duree'] !== $rdv->dureeMinutes() || $battement !== $rdv->buffer_minutes) {
                self::verifierHoraireGarage($service, $debut, $v['duree'], $battement, $rdv, $forcer || ! $heureChangee);
            }

            $vehiculeAjoute = $v['vehicule'] && ! $v['vehicule']->exists;
            if ($vehiculeAjoute) {
                $v['vehicule']->save();
            }

            $adresseCopiee = self::copiesDeLAdresse($v['adresse']);
            $adresseCopiee['travel_fee_cents'] = $v['frais'] ?? $adresseCopiee['travel_fee_cents'];

            $avant = $rdv->status;
            $debutApplique = $proposer ? $rdv->starts_at->copy() : $debut;
            $rdv->forceFill(array_merge($memeService ? [] : self::copiesDuService($service, $debutApplique), $adresseCopiee, [
                'service_id' => $service->id,
                'vehicle_id' => $v['vehicule']?->id,
                'starts_at' => $debutApplique->copy(),
                'ends_at' => $debutApplique->copy()->addMinutes($v['duree']),
                'internal_notes' => $v['notes_internes'],
            ]));
            $champs = self::champsChanges($rdv);

            if ($champs === [] && ! $proposer) {
                throw new AucunChangement('Aucun changement : le rendez-vous reste tel quel.');
            }

            $vers = match (true) {
                $proposer => StatutRendezVous::Proposition,
                $heureChangee => StatutRendezVous::Confirme,
                default => $avant,
            };
            self::autoriser($avant, $vers);

            if ($heureChangee) {
                self::retirerPropositions($rdv);
            }

            $rdv->forceFill(['status' => $vers])->save();
            $details = ['champs' => $champs] + ($vehiculeAjoute ? ['vehicule' => ['ajoute']] : []);

            if ($proposer) {
                AppointmentProposal::query()->create([
                    'appointment_id' => $rdv->id,
                    'proposed_by_user_id' => $auteur->id,
                    'starts_at' => $debut,
                    'ends_at' => $debut->copy()->addMinutes($v['duree']),
                    'message' => $v['message'],
                    'status' => 'en_attente',
                ]);
                $details['propose'] = $debut->format('Y-m-d H:i');
            }

            self::consigner($rdv, $auteur, $proposer ? 'propose' : 'modifie_par_garage', $avant, $vers, $details);
            // Le client est avisé d'une autre date proposée, ou d'un changement qui le concerne (jamais des notes internes).
            // Une demande en attente (ou une autre date proposée) à laquelle le garage applique une heure devient
            // CONFIRMÉE : le courriel le dit (revue Pat, étape 6, D13).
            $evenement = match (true) {
                $proposer => 'propose',
                array_intersect($champs, self::CHAMPS_VUS_PAR_LE_CLIENT) !== [] => $avant !== $vers && $vers === StatutRendezVous::Confirme ? 'deplace_et_confirme_par_garage' : 'deplace_par_garage',
                default => null,
            };
            $rdv->client->noterActivite();

            return $rdv;
        }));
    }

    /** Le garage retire sa proposition : le rendez-vous garde sa date d'origine et son statut d'avant (revue Pat, L5). */
    public static function retirerProposition(Appointment $rdv, User $auteur): Appointment
    {
        return self::annoncer('proposition_retiree', self::sousVerrou(function () use ($rdv, $auteur) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            self::propositionOuverte($rdv);

            $avant = AppointmentEvent::query()->where('appointment_id', $rdv->id)->where('action', 'propose')->latest('id')->value('from_status');
            $vers = $avant === StatutRendezVous::EnAttente->value ? StatutRendezVous::EnAttente : StatutRendezVous::Confirme;

            self::retirerPropositions($rdv);
            self::changerStatut($rdv, $auteur, 'proposition_retiree', $vers);

            return $rdv;
        }));
    }

    // ------------------------------------------------------------------------------------------------ système

    /**
     * Propositions restées sans réponse dont la date est passée (§ 3) : elles tombent, et le rendez-vous repasse EN
     * ATTENTE dans la boîte « À traiter ». Tâche planifiée `rendez-vous:expirer-propositions`.
     */
    public static function expirerPropositions(): int
    {
        $ids = AppointmentProposal::query()->where('status', 'en_attente')->where('starts_at', '<=', now())->pluck('appointment_id')->unique();
        $nombre = 0;
        $aAviser = [];

        foreach ($ids as $id) {
            $nombre += self::sousVerrou(function () use ($id, &$aAviser) {
                $rdv = Appointment::query()->lockForUpdate()->find($id);
                $ouvertes = AppointmentProposal::query()->where('appointment_id', $id)->where('status', 'en_attente')->where('starts_at', '<=', now())->get();

                if ($ouvertes->isEmpty()) {
                    return 0;
                }

                foreach ($ouvertes as $proposition) {
                    $proposition->forceFill(['status' => 'expiree'])->save();
                }

                if ($rdv && $rdv->status === StatutRendezVous::Proposition) {
                    $rdv->forceFill(['status' => StatutRendezVous::EnAttente])->save();
                    self::consigner($rdv, null, 'proposition_expiree', StatutRendezVous::Proposition, StatutRendezVous::EnAttente, null, 'systeme');
                    $aAviser[] = $rdv;
                }

                return $ouvertes->count();
            });
        }

        foreach ($aAviser as $rdv) {
            Avis::rendezVous('proposition_expiree', $rdv);
        }

        return $nombre;
    }

    // ------------------------------------------------------------------------------------------------ outils

    /** Après la transaction (jamais avant : une action annulée n'avise personne), l'avis de l'événement (§ 7). */
    private static function annoncer(string|callable $evenement, Appointment $rdv): Appointment
    {
        $nom = is_callable($evenement) ? $evenement($rdv) : $evenement;

        if ($nom !== null) {
            Avis::rendezVous($nom, $rdv);
        }

        return $rdv;
    }

    private static function verifierVersion(Appointment $rdv, ?string $empreinte): void
    {
        if ($empreinte !== null && ! hash_equals($rdv->empreinte(), $empreinte)) {
            throw new RendezVousChange;
        }
    }

    /** Contrôle d'horaire du garage : conflit → refus ; alertes → refus sauf $forcer. */
    private static function verifierHoraireGarage(Service $service, Carbon $debut, int $duree, int $battement, ?Appointment $exclu, bool $forcer): void
    {
        $controle = CalculCreneaux::controleGarage($service, $debut, $duree, $battement, $exclu);

        if ($controle['conflit'] !== null) {
            throw new Chevauchement($controle['conflit']);
        }

        if ($controle['alertes'] !== [] && ! $forcer) {
            throw new HorsRegles($controle['alertes']);
        }
    }

    /** Pour les actions qui ne déplacent pas de créneau : verrou de ligne, transaction. */
    private static function surLeRendezVous(Appointment $rdv, callable $travail): Appointment
    {
        return DB::transaction(function () use ($rdv, $travail) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            $travail($rdv);

            return $rdv;
        });
    }

    /**
     * @param  array<string, mixed>  $autres  colonnes écrites en même temps
     * @param  array<string, mixed>|null  $details
     */
    private static function changerStatut(Appointment $rdv, User $auteur, string $action, StatutRendezVous $vers, array $autres = [], ?array $details = null): void
    {
        $avant = $rdv->status;
        self::autoriser($avant, $vers);
        $rdv->forceFill(['status' => $vers] + $autres)->save();
        self::consigner($rdv, $auteur, $action, $avant, $vers, $details);
        // Pas d'activité du client ici : accepter, refuser, annuler ou noter absent est un geste du garage (modélisation
        // § 2.5 : « créé, modifié ou terminé » ; revue Pat, L3).
    }

    private static function autoriser(StatutRendezVous $de, StatutRendezVous $vers): void
    {
        if (! in_array($vers->value, self::TRANSITIONS[$de->value] ?? [], true)) {
            throw new TransitionInterdite;
        }
    }

    /** @param  ?int  $attendue  la proposition que le client a vue (revue Pat, étape 4, P4) */
    private static function propositionOuverte(Appointment $rdv, ?int $attendue = null): AppointmentProposal
    {
        $proposition = $rdv->status === StatutRendezVous::Proposition
            ? AppointmentProposal::query()->where('appointment_id', $rdv->id)->where('status', 'en_attente')->latest('id')->lockForUpdate()->first()
            : null;

        if ($proposition === null) {
            throw new TransitionInterdite('Cette proposition n\'attend plus de réponse.');
        }

        if ($attendue !== null && (int) $proposition->id !== $attendue) {
            throw new TransitionInterdite('Le garage vient de changer sa proposition : relisez-la avant de répondre.');
        }

        return $proposition;
    }

    private static function retirerPropositions(Appointment $rdv): void
    {
        AppointmentProposal::query()->where('appointment_id', $rdv->id)->where('status', 'en_attente')
            ->update(['status' => 'retiree', 'updated_at' => now()]);
    }

    /** @return list<string> */
    private static function champsChanges(Appointment $rdv): array
    {
        return array_values(array_diff(array_keys($rdv->getDirty()), ['updated_at']));
    }

    /** Valeurs copiées du service et des réglages au moment de la réservation (§ 2.3). */
    private static function copiesDuService(Service $service, Carbon $debut): array
    {
        return [
            'service_id' => $service->id,
            'starts_at' => $debut->copy(),
            'ends_at' => $debut->copy()->addMinutes($service->duration_minutes),
            'buffer_minutes' => $service->buffer_minutes,
            'price_type' => $service->price_type,
            'price_cents' => $service->price_cents,
            'price_shown' => $service->show_price,
            'tax_rates' => Estimation::tauxEnVigueur(),
        ];
    }

    /** @param  array{address_line: string, city: string, postal_code: string}  $adresse */
    private static function copiesDeLAdresse(array $adresse): array
    {
        $zone = Deplacement::zone($adresse['postal_code'], $adresse['city']);

        return [
            'address_line' => $adresse['address_line'],
            'city' => $adresse['city'],
            'postal_code' => $adresse['postal_code'],
            'travel_zone' => $zone,
            'travel_fee_cents' => Deplacement::frais($zone),
        ];
    }

    /** Suppression du compte demandée : aucun nouveau rendez-vous (revue Pat, étape 6, D9). Relu sous verrou. */
    private static function verifierSansSuppression(Client $client, bool $parLeGarage): void
    {
        $frais = Client::withTrashed()->find($client->getKey(), ['id', 'deletion_requested_at']);

        if ($frais?->deletion_requested_at !== null) {
            throw $parLeGarage ? SuppressionEnCours::pourLeGarage($frais) : SuppressionEnCours::pourLeClient();
        }
    }

    /** Le véhicule doit être celui du client (revue Pat, E4a : la porte ne se fie pas au seul contrôleur). */
    private static function verifierVehicule(?Vehicle $vehicule, Client $client): void
    {
        if ($vehicule !== null && (int) $vehicule->client_id !== (int) $client->getKey()) {
            throw new \DomainException('Ce véhicule n\'appartient pas à ce client.');
        }
    }

    /** @param  array<string, mixed>|null  $changements  noms de champs et dates seulement, jamais une adresse ni un motif */
    private static function consigner(Appointment $rdv, ?User $auteur, string $action, ?StatutRendezVous $de, ?StatutRendezVous $vers, ?array $changements = null, ?string $acteur = null): void
    {
        $acteur ??= $auteur ? 'garage' : 'client';

        AppointmentEvent::query()->create([
            'appointment_id' => $rdv->id,
            'actor_type' => $acteur,
            'actor_id' => match ($acteur) {
                'garage' => $auteur?->id,
                'client' => $rdv->client_id,
                default => null,
            },
            'action' => $action,
            'from_status' => $de?->value,
            'to_status' => $vers?->value,
            'changes' => $changements,
        ]);
    }

    /** Un verrou par base : les tests, l'application locale, une démo et la production ne se bloquent pas (revue Pat, L2). */
    private static function verrou(): string
    {
        return 'garage-bosspam:creneaux:'.DB::connection()->getDatabaseName();
    }

    /** @template T @param callable(): T $travail @return T */
    private static function sousVerrou(callable $travail): mixed
    {
        $obtenu = (int) (DB::selectOne('SELECT GET_LOCK(?, ?) AS obtenu', [self::verrou(), (int) config('garage.verrou_secondes', 10)])->obtenu ?? 0);

        if ($obtenu !== 1) {
            throw new CalendrierOccupe; // traité comme un créneau pris, avec un message (revue Pat, H2)
        }

        try {
            return DB::transaction($travail);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS libere', [self::verrou()]);
        }
    }
}
