<?php

namespace App\Support;

use App\Http\Controllers\Public\DemandeController;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\ServiceRequest;
use App\Models\Vehicle;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Les données d'un client, lisibles et structurées (Loi 25 : accès et portabilité ; modélisation § 2.5).
 *
 * - Pour le CLIENT (portabilité) : ce qui a été recueilli auprès de lui et ses rendez-vous, sans les notes internes
 *   du garage ni le journal technique.
 * - Pour le PROPRIÉTAIRE (réponse à une demande d'accès, qui couvre tout renseignement détenu) : `$complet` ajoute
 *   les notes internes, le prix non montré, le motif d'un refus de demande, le journal de chaque rendez-vous, les avis
 *   reçus et ceux du personnel qui le nomment, et le journal d'activité qui le concerne.
 * - Pour les deux : les photos encore détenues (corbeille comprise), les autres dates proposées par le garage et leur
 *   message, et les champs propres des demandes envoyées depuis le site (revue Pat, étape 6, D7).
 *
 * Jamais : mot de passe, code d'activation (empreinte ou copie), jetons.
 */
final class DonneesClient
{
    /**
     * Libellés lisibles des clés (page « Mes données ») : les clés JSON restent sans accents, les libellés en ont
     * (revue Pat, étape 6, D19). Une clé absente d'ici est affichée telle quelle, première lettre en capitale.
     */
    public const LIBELLES = [
        'reference' => 'Référence', 'prenom' => 'Prénom', 'nom' => 'Nom', 'courriel' => 'Courriel', 'telephone' => 'Téléphone',
        'adresse' => 'Adresse', 'ville' => 'Ville', 'code_postal' => 'Code postal', 'preference_de_contact' => 'Préférence de contact',
        'compte_cree_le' => 'Compte créé le', 'compte_active_le' => 'Compte activé le', 'derniere_activite' => 'Dernière activité',
        'suppression_demandee_le' => 'Suppression demandée le', 'politique_de_confidentialite' => 'Politique de confidentialité',
        'version' => 'Version', 'le' => 'Le', 'marque' => 'Marque', 'modele' => 'Modèle', 'annee' => 'Année', 'plaque' => 'Plaque',
        'niv' => 'NIV', 'kilometrage' => 'Kilométrage', 'derniere_vidange' => 'Dernière vidange', 'date' => 'Date', 'km' => 'Km',
        'intervalle_vidange' => 'Intervalle de vidange', 'mois' => 'Mois', 'rappels_de_vidange' => 'Rappels de vidange',
        'actifs' => 'Actifs', 'consentement_le' => 'Consentement donné le', 'retrait_le' => 'Consentement retiré le',
        'pneus' => 'Pneus', 'dimension' => 'Dimension', 'saison' => 'Saison', 'sur_jantes' => 'Sur jantes', 'notes' => 'Notes',
        'retire_le' => 'Retiré le', 'debut' => 'Début', 'fin' => 'Fin', 'service' => 'Service', 'statut' => 'Statut',
        'vehicule' => 'Véhicule', 'zone' => 'Zone', 'estimation' => 'Estimation', 'type_de_prix' => 'Type de prix',
        'prix_cents' => 'Prix', 'frais_deplacement_cents' => 'Frais de déplacement', 'votre_mot' => 'Votre mot',
        'motif_du_garage' => 'Motif du garage', 'kilometrage_releve' => 'Kilométrage relevé', 'recue_le' => 'Reçue le',
        'message' => 'Message', 'consentement' => 'Consentement', 'periode_souhaitee' => 'Période souhaitée',
        'proposee_le' => 'Proposée le', 'repondue_le' => 'Réponse le', 'autres_dates_proposees' => 'Autres dates proposées',
        'type' => 'Type', 'ajoutee_le' => 'Ajoutée le', 'retiree_le' => 'Retirée le', 'photos' => 'Photos', 'ref' => 'Référence',
    ];

    /** « derniere_vidange.date » → « Dernière vidange — Date ». */
    public static function libelle(string $cle): string
    {
        return collect(explode('.', $cle))->reject(fn ($morceau) => ctype_digit($morceau))
            ->map(fn ($morceau) => self::LIBELLES[$morceau] ?? ucfirst(str_replace('_', ' ', $morceau)))->implode(' — ');
    }

    /** @return array<string, mixed> */
    public static function pour(Client $client, bool $complet = false): array
    {
        $date = fn ($d) => $d?->format('Y-m-d H:i');
        // Corbeille comprise : une photo retirée reste détenue 30 jours (revue Pat, étape 6, D7).
        $photos = fn (string $type, int $id) => Attachment::withTrashed()->where('attachable_type', $type)->where('attachable_id', $id)
            ->get()->map(fn (Attachment $p) => ['ref' => $p->ref, 'type' => $p->mime, 'ajoutee_le' => $date($p->created_at), 'retiree_le' => $date($p->deleted_at)])->all();

        return [
            'export' => [
                'garage' => reglage('garage.nom_legal') ?: reglage('garage.nom'),
                'responsable_protection_renseignements' => reglage('confidentialite.responsable_nom'),
                'genere_le' => $date(now()),
                'version_politique' => config('garage.politique_version'),
                'portee' => $complet ? 'complète (demande d\'accès traitée par le garage)' : 'données recueillies auprès de vous (portabilité)',
            ],
            'profil' => [
                'reference' => $client->ref,
                'prenom' => $client->first_name,
                'nom' => $client->last_name,
                'courriel' => $client->email,
                'telephone' => $client->phone,
                'adresse' => $client->address_line,
                'ville' => $client->city,
                'code_postal' => $client->postal_code,
                'preference_de_contact' => $client->contact_preference,
                'compte_cree_le' => $date($client->created_at),
                'compte_active_le' => $date($client->activated_at),
                'derniere_activite' => $date($client->last_activity_at),
                'suppression_demandee_le' => $date($client->deletion_requested_at),
            ] + ($complet ? ['notes_internes_du_garage' => $client->internal_notes ?? null] : []),
            'consentements' => [
                'politique_de_confidentialite' => ['version' => $client->privacy_policy_version, 'le' => $date($client->privacy_consent_at)],
            ],
            'vehicules' => Vehicle::withTrashed()->where('client_id', $client->id)->get()->map(fn (Vehicle $v) => [
                'reference' => $v->ref, 'marque' => $v->make, 'modele' => $v->model, 'annee' => $v->year, 'plaque' => $v->plate,
                'niv' => $v->vin, 'kilometrage' => $v->mileage, 'derniere_vidange' => ['date' => $v->oil_last_change_date?->toDateString(), 'km' => $v->oil_last_change_km],
                'intervalle_vidange' => ['km' => $v->oil_interval_km, 'mois' => $v->oil_interval_months],
                'rappels_de_vidange' => ['actifs' => $v->oil_reminders_enabled, 'consentement_le' => $date($v->oil_reminders_consented_at), 'retrait_le' => $date($v->oil_reminders_withdrawn_at)],
                'pneus' => ['dimension' => $v->tire_size, 'saison' => $v->tire_season?->value, 'sur_jantes' => $v->tires_on_rims],
                'notes' => $v->notes, 'retire_le' => $date($v->deleted_at), 'photos' => $photos('vehicule', $v->id),
            ])->all(),
            'rendez_vous' => Appointment::withTrashed()->where('client_id', $client->id)->with(['service', 'vehicle', 'evenements', 'propositions'])->orderBy('starts_at')->get()
                ->map(fn (Appointment $r) => [
                    'reference' => $r->ref, 'debut' => $date($r->starts_at), 'fin' => $date($r->ends_at), 'service' => $r->service?->name,
                    'statut' => $r->status->libelle(), 'vehicule' => $r->vehicle?->ref,
                    'adresse' => ['adresse' => $r->address_line, 'ville' => $r->city, 'code_postal' => $r->postal_code, 'zone' => $r->travel_zone->libelle()],
                    // Le prix non montré au client est détenu : il figure dans la réponse complète du propriétaire.
                    'estimation' => ['type_de_prix' => $r->price_type->value, 'prix_cents' => $r->price_shown || $complet ? $r->price_cents : null, 'frais_deplacement_cents' => $r->travel_fee_cents]
                        + ($complet ? ['prix_montre_au_client' => $r->price_shown] : []),
                    'votre_mot' => $r->client_notes, 'motif_du_garage' => $r->status_reason, 'kilometrage_releve' => $r->mileage_at_service,
                    'autres_dates_proposees' => $r->propositions->sortBy('id')->map(fn (AppointmentProposal $p) => [
                        'proposee_le' => $date($p->created_at), 'debut' => $date($p->starts_at), 'fin' => $date($p->ends_at),
                        'message' => $p->message, 'statut' => $p->status, 'repondue_le' => $date($p->responded_at),
                    ])->values()->all(),
                    'photos' => $photos('rendez_vous', $r->id),
                ] + ($complet ? [
                    'notes_internes_du_garage' => $r->internal_notes,
                    'journal' => $r->evenements->map(fn ($e) => ['le' => $date($e->created_at), 'quoi' => $e->libelle(), 'par' => $e->actor_type])->all(),
                ] : []))->all(),
            'demandes_envoyees_depuis_le_site' => $client->demandes()->with('service')->get()->map(fn (ServiceRequest $d) => [
                'reference' => $d->ref, 'recue_le' => $date($d->created_at),
                'prenom' => $d->first_name, 'nom' => $d->last_name, 'courriel' => $d->email, 'telephone' => $d->phone,
                'ville' => $d->city, 'code_postal' => $d->postal_code,
                'vehicule' => ['marque' => $d->vehicle_make, 'modele' => $d->vehicle_model, 'annee' => $d->vehicle_year],
                'service' => $d->service?->name, 'periode_souhaitee' => DemandeController::PERIODES[$d->preferred_period] ?? $d->preferred_period,
                'message' => $d->message, 'photos' => $photos('demande', $d->id),
                'consentement' => ['le' => $date($d->consent_at), 'version' => $d->privacy_policy_version], 'statut' => $d->status->libelle(),
            ] + ($complet ? ['motif_du_refus' => $d->refusal_reason] : []))->all(),
        ] + ($complet ? self::detenuParLeGarage($client, $date) : []);
    }

    /**
     * Ce que le garage détient en plus, dans ses propres outils : les avis reçus par le client, ceux du personnel
     * qui le nomment, et le journal d'activité qui le concerne (réponse complète à une demande d'accès).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private static function detenuParLeGarage(Client $client, \Closure $date): array
    {
        $avis = fn ($lignes) => $lignes->map(function ($n) use ($date) {
            $donnees = json_decode($n->data, true) ?: [];

            return ['le' => $date(Carbon::parse($n->created_at)), 'titre' => $donnees['titre'] ?? null, 'texte' => $donnees['texte'] ?? null];
        })->values()->all();

        return [
            'avis_recus_dans_votre_espace' => $avis(DB::table('notifications')->where('notifiable_type', $client->getMorphClass())->where('notifiable_id', $client->id)->orderBy('created_at')->get()),
            'avis_du_personnel_qui_vous_nomment' => $avis(DB::table('notifications')->where('notifiable_type', '!=', $client->getMorphClass())
                ->where('data', 'like', '%"client_ref":"'.$client->ref.'"%')->orderBy('created_at')->get()),
            'journal_d_activite' => ActivityLog::query()->with('auteur:id,name')->where('subject_type', $client->getMorphClass())->where('subject_id', $client->id)
                ->orderBy('id')->get()->map(fn (ActivityLog $l) => [
                    'le' => $date($l->created_at), 'quoi' => $l->action->libelle(), 'par' => $l->auteur?->name ?? ($l->user_id ? 'employé parti' : 'le client ou le système'),
                ])->all(),
        ];
    }
}
