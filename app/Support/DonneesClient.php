<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\Vehicle;

/**
 * Les données d'un client, lisibles et structurées (Loi 25 : accès et portabilité ; modélisation § 2.5).
 *
 * - Pour le CLIENT (portabilité) : ce qui a été recueilli auprès de lui et ses rendez-vous, sans les notes internes
 *   du garage ni le journal technique.
 * - Pour le PROPRIÉTAIRE (réponse à une demande d'accès, qui couvre tout renseignement détenu) : `$complet` ajoute
 *   les notes internes et le journal de chaque rendez-vous.
 *
 * Jamais : mot de passe, code d'activation (empreinte ou copie), jetons.
 */
final class DonneesClient
{
    /** @return array<string, mixed> */
    public static function pour(Client $client, bool $complet = false): array
    {
        $date = fn ($d) => $d?->format('Y-m-d H:i');
        $photos = fn (string $type, int $id) => Attachment::query()->where('attachable_type', $type)->where('attachable_id', $id)
            ->get()->map(fn (Attachment $p) => ['ref' => $p->ref, 'type' => $p->mime, 'ajoutee_le' => $date($p->created_at)])->all();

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
                'rappels_de_vidange' => ['actifs' => $v->oil_reminders_enabled, 'consentement_le' => $date($v->oil_reminders_consented_at)],
                'pneus' => ['dimension' => $v->tire_size, 'saison' => $v->tire_season?->value, 'sur_jantes' => $v->tires_on_rims],
                'notes' => $v->notes, 'retire_le' => $date($v->deleted_at), 'photos' => $photos('vehicule', $v->id),
            ])->all(),
            'rendez_vous' => Appointment::withTrashed()->where('client_id', $client->id)->with(['service', 'vehicle', 'evenements'])->orderBy('starts_at')->get()
                ->map(fn (Appointment $r) => [
                    'reference' => $r->ref, 'debut' => $date($r->starts_at), 'fin' => $date($r->ends_at), 'service' => $r->service?->name,
                    'statut' => $r->status->libelle(), 'vehicule' => $r->vehicle?->ref,
                    'adresse' => ['adresse' => $r->address_line, 'ville' => $r->city, 'code_postal' => $r->postal_code, 'zone' => $r->travel_zone->libelle()],
                    'estimation' => ['type_de_prix' => $r->price_type->value, 'prix_cents' => $r->price_shown ? $r->price_cents : null, 'frais_deplacement_cents' => $r->travel_fee_cents],
                    'votre_mot' => $r->client_notes, 'motif_du_garage' => $r->status_reason, 'kilometrage_releve' => $r->mileage_at_service,
                    'photos' => $photos('rendez_vous', $r->id),
                ] + ($complet ? [
                    'notes_internes_du_garage' => $r->internal_notes,
                    'journal' => $r->evenements->map(fn ($e) => ['le' => $date($e->created_at), 'quoi' => $e->libelle(), 'par' => $e->actor_type])->all(),
                ] : []))->all(),
            'demandes_envoyees_depuis_le_site' => $client->demandes()->get()->map(fn ($d) => [
                'reference' => $d->ref, 'recue_le' => $date($d->created_at), 'service' => $d->service?->name, 'message' => $d->message,
                'consentement' => ['le' => $date($d->consent_at), 'version' => $d->privacy_policy_version], 'statut' => $d->status->libelle(),
            ])->all(),
        ];
    }
}
