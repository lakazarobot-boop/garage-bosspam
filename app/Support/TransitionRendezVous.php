<?php

namespace App\Support;

use App\Enums\ModeConfirmation;
use App\Enums\StatutRendezVous;
use App\Exceptions\AucunChangement;
use App\Exceptions\CalendrierOccupe;
use App\Exceptions\CreneauPris;
use App\Exceptions\PlafondAtteint;
use App\Exceptions\RendezVousNonModifiable;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\Client;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * La seule porte pour créer un rendez-vous ou changer son statut (modélisation § 3). Elle écrit le journal du
 * rendez-vous (`appointment_events`) et, pour ce qui touche un créneau, refait le calcul SOUS VERROU MySQL
 * (`GET_LOCK`) : deux clients qui visent le même créneau en même temps, un seul l'obtient (§ 4.1, critère 10).
 * Étape 3 : réserver, modifier et annuler côté client. Étape 4 : accepter, refuser, proposer, terminer…
 */
final class TransitionRendezVous
{
    private const VERROU = 'garage-bosspam:creneaux';

    /**
     * @param  array{address_line: string, city: string, postal_code: string}  $adresse
     */
    public static function reserver(Client $client, Service $service, ?Vehicle $vehicule, array $adresse, Carbon $debut, ?string $notes, ?User $auteur = null): Appointment
    {
        self::verifierVehicule($vehicule, $client);

        return self::sousVerrou(function () use ($client, $service, $vehicule, $adresse, $debut, $notes, $auteur) {
            // Relu sous verrou : actif, durée et prix tels qu'ils sont à l'instant d'écrire (revue Pat, H4).
            $service = Service::query()->findOrFail($service->getKey());

            // Plafond de rendez-vous à venir (décision du créateur, 2026-11-17) : compté SOUS VERROU, deux onglets
            // ne le dépassent pas. Le garage n'y est pas soumis.
            if ($auteur === null && $client->plafondAtteint()) {
                throw new PlafondAtteint;
            }

            if (! $service->is_active || ! CalculCreneaux::estLibre($service, $debut)) {
                throw new CreneauPris;
            }

            // Créé par le garage : confirmé d'emblée (§ 3) ; par le client : selon le service (D7).
            $statut = $auteur || $service->approval_mode === ModeConfirmation::Automatique ? StatutRendezVous::Confirme : StatutRendezVous::EnAttente;

            $rdv = new Appointment;
            $rdv->forceFill(self::copiesDuService($service, $debut) + self::copiesDeLAdresse($adresse) + [
                'vehicle_id' => $vehicule?->id,
                'client_id' => $client->id,
                'status' => $statut,
                'client_notes' => $notes,
                'source' => $auteur ? 'garage' : 'client',
            ])->save();

            self::consigner($rdv, $auteur, 'cree', null, $statut);
            $client->noterActivite();

            return $rdv;
        });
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

        return self::sousVerrou(function () use ($rdv, $service, $vehicule, $adresse, $debut, $notes) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());
            $service = Service::query()->findOrFail($service->getKey());

            if (! $rdv->modifiableParLeClient()) {
                throw new RendezVousNonModifiable;
            }

            if (! $service->is_active || ! CalculCreneaux::estLibre($service, $debut, $rdv)) {
                throw new CreneauPris;
            }

            // Les montants restent FIGÉS (§ 2.3), corrections du garage comprises : on ne reprend le tarif du jour
            // que si le client change de service, et les frais que si la zone change (revue Pat, D3).
            $memeService = (int) $rdv->service_id === (int) $service->id;
            $duree = $memeService ? (int) $rdv->starts_at->diffInMinutes($rdv->ends_at) : $service->duration_minutes;
            $adresseCopiee = self::copiesDeLAdresse($adresse);
            if ($adresseCopiee['travel_zone'] === $rdv->travel_zone) {
                unset($adresseCopiee['travel_zone'], $adresseCopiee['travel_fee_cents']);
            }

            $avant = $rdv->status;
            $rdv->forceFill(($memeService ? [] : self::copiesDuService($service, $debut)) + $adresseCopiee + [
                'service_id' => $service->id,
                'vehicle_id' => $vehicule?->id,
                'starts_at' => $debut->copy(),
                'ends_at' => $debut->copy()->addMinutes($duree),
                'client_notes' => $notes,
            ]);
            $champs = array_values(array_diff(array_keys($rdv->getDirty()), ['updated_at']));

            if ($champs === []) {
                throw new AucunChangement; // rien ne change : le rendez-vous garde sa confirmation (revue Pat, D5)
            }

            $rdv->forceFill(['status' => StatutRendezVous::EnAttente])->save();

            self::consigner($rdv, null, 'modifie_par_client', $avant, StatutRendezVous::EnAttente, ['champs' => $champs]);
            $rdv->client->noterActivite();

            return $rdv;
        });
    }

    public static function annulerParClient(Appointment $rdv): Appointment
    {
        return DB::transaction(function () use ($rdv) {
            $rdv = Appointment::query()->lockForUpdate()->findOrFail($rdv->getKey());

            if (! $rdv->modifiableParLeClient()) {
                throw new RendezVousNonModifiable;
            }

            $avant = $rdv->status;
            $rdv->forceFill(['status' => StatutRendezVous::Annule])->save();
            self::consigner($rdv, null, 'annule_par_client', $avant, StatutRendezVous::Annule);
            $rdv->client->noterActivite();

            return $rdv;
        });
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

    /** Le véhicule doit être celui du client (revue Pat, E4a : la porte ne se fie pas au seul contrôleur). */
    private static function verifierVehicule(?Vehicle $vehicule, Client $client): void
    {
        if ($vehicule !== null && (int) $vehicule->client_id !== (int) $client->getKey()) {
            throw new \DomainException('Ce véhicule n\'appartient pas à ce client.');
        }
    }

    /** @param  array<string, mixed>|null  $changements  noms de champs et dates seulement, jamais une adresse */
    private static function consigner(Appointment $rdv, ?User $auteur, string $action, ?StatutRendezVous $de, ?StatutRendezVous $vers, ?array $changements = null): void
    {
        AppointmentEvent::query()->create([
            'appointment_id' => $rdv->id,
            'actor_type' => $auteur ? 'garage' : 'client',
            'actor_id' => $auteur?->id ?? $rdv->client_id,
            'action' => $action,
            'from_status' => $de?->value,
            'to_status' => $vers?->value,
            'changes' => $changements,
        ]);
    }

    /** @template T @param callable(): T $travail @return T */
    private static function sousVerrou(callable $travail): mixed
    {
        $obtenu = (int) (DB::selectOne('SELECT GET_LOCK(?, 10) AS obtenu', [self::VERROU])->obtenu ?? 0);

        if ($obtenu !== 1) {
            throw new CalendrierOccupe; // traité comme un créneau pris, avec un message (revue Pat, H2)
        }

        try {
            return DB::transaction($travail);
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS libere', [self::VERROU]);
        }
    }
}
