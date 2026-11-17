<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\Client;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Notifications\Client\AvisConservation;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Destructions AUTOMATIQUES (cahier § 7.1, modélisation § 2.5), tâches quotidiennes. Chaque passage écrit une ligne
 * `retention_runs` : des NOMBRES par catégorie et des erreurs sans donnée personnelle ; jamais une donnée détruite.
 * Une catégorie qui échoue n'empêche pas les autres.
 */
final class Conservation
{
    /** 35 mois sans activité : avis par courriel, une fois ; le client garde son compte en se connectant. */
    public static function aviser(): array
    {
        return self::passage('confidentialite:aviser', function (array &$nombres) {
            $seuil = now()->subMonths(self::duree('compte_inactif_mois'))->addDays(self::duree('avis_jours_avant'));
            $nombres['avis'] = 0;

            foreach (self::inactifsDepuis($seuil)->whereNull('retention_notice_sent_at')->whereNull('deletion_requested_at')->get() as $client) {
                $client->forceFill(['retention_notice_sent_at' => now()])->saveQuietly();
                Avis::auClient($client, new AvisConservation($client));
                $nombres['avis']++;
            }
        });
    }

    public static function purger(): array
    {
        return self::passage('confidentialite:purger', function (array &$nombres, array &$erreurs) {
            $etape = function (string $categorie, Closure $travail) use (&$nombres, &$erreurs) {
                try {
                    $nombres[$categorie] = $travail();
                } catch (Throwable $erreur) {
                    $nombres[$categorie] = 0;
                    $erreurs[] = $categorie.' : '.Porte::sansCourriel(mb_substr($erreur->getMessage(), 0, 300));
                }
            };

            // Comptes : 36 mois sans activité ET avis envoyé depuis 30 jours (jamais sans avis).
            $etape('comptes_inactifs', fn () => self::detruireClients(
                self::inactifsDepuis(now()->subMonths(self::duree('compte_inactif_mois')))
                    ->where('retention_notice_sent_at', '<=', now()->subDays(self::duree('avis_jours_avant')))->get()));

            // Suppression demandée (Loi 25) : au plus 30 jours.
            $etape('suppressions_demandees', fn () => self::detruireClients(
                Client::withTrashed()->where('deletion_requested_at', '<=', now()->subDays(self::duree('suppression_demandee_jours')))->get()));

            // Fiche client mise à la corbeille : 30 jours.
            $etape('clients_corbeille', fn () => self::detruireClients(
                Client::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::duree('corbeille_jours')))->get()));

            // Demandes de visiteurs non converties : 24 mois après le dernier échange.
            $etape('demandes', function () {
                $demandes = ServiceRequest::query()->where('status', '!=', 'convertie')
                    ->where('last_exchange_at', '<=', now()->subMonths(self::duree('demande_mois')))->get();
                $demandes->each(fn ($d) => Destruction::demande($d));

                return $demandes->count();
            });

            // Photos de rendez-vous : 12 mois après le rendez-vous.
            $etape('photos_rendez_vous', fn () => Destruction::photos(Attachment::withTrashed()->where('attachable_type', 'rendez_vous')
                ->whereIn('attachable_id', Appointment::withTrashed()->where('starts_at', '<=', now()->subMonths(self::duree('photos_rendez_vous_mois')))->select('id'))
                ->get()));

            // Corbeille du client : véhicules et photos, 30 jours.
            $etape('vehicules_corbeille', function () {
                $vehicules = Vehicle::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::duree('corbeille_jours')))->get();
                $vehicules->each(fn ($v) => Destruction::vehicule($v));

                return $vehicules->count();
            });
            $etape('photos_corbeille', fn () => Destruction::photos(Attachment::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::duree('corbeille_jours')))->get()));

            // Employés partis : 12 mois après leur désactivation.
            $etape('employes_partis', fn () => User::query()->where('role', Role::Employe->value)->where('is_active', false)
                ->where('deactivated_at', '<=', now()->subMonths(self::duree('employe_parti_mois')))->get()->each->delete()->count());

            // Journal d'activité et avis de la cloche : 12 mois.
            $etape('journal', fn () => ActivityLog::query()->where('created_at', '<=', now()->subMonths(self::duree('journal_mois')))->delete());
            $etape('avis_cloche', fn () => DB::table('notifications')->where('created_at', '<=', now()->subMonths(self::duree('journal_mois')))->delete());
        });
    }

    /** La date d'activité : dernière activité, sinon la création de la fiche. */
    private static function inactifsDepuis(\DateTimeInterface $seuil)
    {
        return Client::query()->whereRaw('COALESCE(last_activity_at, created_at) <= ?', [$seuil]);
    }

    private static function detruireClients($clients): int
    {
        foreach ($clients as $client) {
            Destruction::client($client);
        }

        return $clients->count();
    }

    private static function duree(string $cle): int
    {
        return (int) config('conservation.'.$cle);
    }

    /** @return array{counts: array<string, int>, errors: list<string>} */
    private static function passage(string $tache, Closure $travail): array
    {
        $debut = now();
        $nombres = [];
        $erreurs = [];

        try {
            $travail($nombres, $erreurs);
        } catch (Throwable $erreur) {
            $erreurs[] = Porte::sansCourriel(mb_substr($erreur->getMessage(), 0, 300));
        }

        DB::table('retention_runs')->insert([
            'task' => $tache, 'counts' => json_encode($nombres), 'errors' => $erreurs === [] ? null : json_encode($erreurs, JSON_UNESCAPED_UNICODE),
            'started_at' => $debut, 'finished_at' => now(),
        ]);

        return ['counts' => $nombres, 'errors' => $erreurs];
    }
}
