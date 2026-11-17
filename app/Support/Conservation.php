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
use App\Notifications\Garage\RendezVousRetires;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Destructions AUTOMATIQUES (cahier § 7.1, modélisation § 2.5), tâches quotidiennes. Chaque passage écrit une ligne
 * `retention_runs` : des NOMBRES par catégorie et des erreurs sans donnée personnelle ; jamais une donnée détruite.
 * Une catégorie qui échoue n'empêche pas les autres.
 */
final class Conservation
{
    /**
     * 35 mois sans activité : avis par courriel, une fois ; le client garde son compte par une connexion (ou, s'il ne
     * peut pas se connecter, en contactant le garage). L'envoi est SYNCHRONE et la marque n'est posée qu'APRÈS un
     * envoi réussi : un courriel non parti est réessayé la nuit suivante, et la purge, qui exige 30 jours depuis la
     * marque, ne détruit jamais un compte dont l'avis n'est pas parti (revue Pat, étape 6, D2).
     */
    public static function aviser(): array
    {
        return self::passage('confidentialite:aviser', function (array &$nombres, array &$erreurs) {
            $seuil = now()->subMonths(self::duree('compte_inactif_mois'))->addDays(self::duree('avis_jours_avant'));
            $nombres['avis'] = 0;
            $echecs = 0;

            foreach (self::inactifsDepuis($seuil)->whereNull('retention_notice_sent_at')->whereNull('deletion_requested_at')->get() as $client) {
                try {
                    $client->notify(new AvisConservation($client));
                } catch (Throwable $erreur) {
                    $echecs++;
                    Log::error('Avis de conservation non parti', ['client' => $client->ref, 'erreur' => Porte::sansCourriel(mb_substr($erreur->getMessage(), 0, 300))]);

                    continue;
                }

                $client->forceFill(['retention_notice_sent_at' => now()])->saveQuietly();
                $nombres['avis']++;
            }

            if ($echecs > 0) {
                $nombres['avis_en_echec'] = $echecs;
                $erreurs[] = $echecs.' avis non parti'.($echecs > 1 ? 's' : '').' (courriel en échec) : nouvel essai la nuit prochaine ; aucun compte n\'est détruit sans avis parti.';
            }
        });
    }

    /**
     * Le garage garde un dossier avisé (le client a répondu au courriel ou appelé) : l'activité repart à zéro.
     * Sert aux clients qui ne peuvent pas se connecter (invités, désactivés) — revue Pat, étape 6, D8.
     */
    public static function garder(Client $client): void
    {
        $client->noterActivite();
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

            // Suppression demandée (Loi 25) : au plus 30 jours. Le client et le garage lisent « au plus tard le J+30 » :
            // une demande faite à 9 h est détruite au passage de 4 h du J+30, pas le lendemain (revue Pat, étape 6, D6).
            // Un rendez-vous encore à venir part avec le compte : le garage en est avisé, sans nom (revue Pat, D9).
            $etape('suppressions_demandees', function () {
                $clients = Client::withTrashed()->where('deletion_requested_at', '<=', now()->subDays(self::duree('suppression_demandee_jours'))->endOfDay())->get();

                foreach ($clients as $client) {
                    $aVenir = Appointment::query()->where('client_id', $client->id)->where('starts_at', '>=', now())->with('service:id,name')->orderBy('starts_at')->get()
                        ->filter(fn (Appointment $r) => $r->status->retientUnCreneau())
                        ->map(fn (Appointment $r) => Format::date($r->starts_at).', '.Format::heureRonde($r->starts_at).' ('.($r->service?->name ?? 'service supprimé').')')
                        ->values()->all();

                    Destruction::client($client);

                    if ($aVenir !== []) {
                        Avis::auGarage('rendez_vous', new RendezVousRetires($client->ref, $aVenir));
                    }
                }

                return $clients->count();
            });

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

            // Journaux du serveur (storage/logs) : 12 mois, comme le dit la politique (revue Pat, étape 6, D16). Le canal
            // quotidien en garde 365 fichiers ; ceci efface en plus tout fichier plus vieux (journal peu écrit, ancien
            // fichier unique).
            $etape('journaux_serveur', function () {
                $limite = now()->subMonths(self::duree('journal_mois'))->getTimestamp();
                $vieux = array_filter(glob(rtrim((string) config('conservation.dossier_journaux'), '/').'/*.log') ?: [], fn (string $f) => @filemtime($f) !== false && filemtime($f) < $limite);
                array_map('unlink', $vieux);

                return count($vieux);
            });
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
