<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;
use App\Notifications\AvisBase;
use App\Notifications\Client\AvisRendezVous as AvisClient;
use App\Notifications\Garage\AvisRendezVous as AvisGarage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as Envoi;
use Throwable;

/**
 * Les avis (cahier M12, modélisation § 7) : courriel + cloche. Une seule porte pour les envoyer.
 *
 * - « Garage » = le propriétaire et les employés ACTIFS qui ont le droit concerné ; la cloche pour tous, le courriel
 *   seulement si ni le propriétaire ni l'employé ne l'ont coupé (User::recoitLesAvisParCourriel). Le droit est gardé
 *   avec l'avis : la cloche ne montre que ce que les droits ACTUELS laissent voir (User::avisVisibles).
 * - Tout part APRÈS la réponse (`defer`) : une lenteur du serveur de courriel ne bloque jamais une page (§ 7).
 * - Un échec d'envoi est journalisé SANS adresse courriel (Loi 25) et ne casse rien.
 */
final class Avis
{
    /** Événements du rendez-vous → [avis au client ?, droit du personnel avisé ?] (modélisation § 7). */
    private const RENDEZ_VOUS = [
        'reserve_en_attente' => ['client' => 'en_attente', 'garage' => 'a_valider'],      // 4
        'reserve_confirme' => ['client' => 'confirme', 'garage' => 'nouveau_confirme'],   // 5 (automatique)
        'pris_par_garage' => ['client' => 'confirme'],                                    // 5
        'accepte' => ['client' => 'confirme'],                                            // 5
        'refuse' => ['client' => 'refuse'],                                               // 6
        'deplace_par_garage' => ['client' => 'deplace'],                                  // 7
        'deplace_et_confirme_par_garage' => ['client' => 'deplace_confirme'],             // 7 + 5 (revue Pat, D13)
        'propose' => ['client' => 'propose'],                                             // 8
        'proposition_acceptee' => ['garage' => 'proposition_acceptee'],                  // 9
        'proposition_refusee' => ['garage' => 'proposition_refusee'],                    // 9
        'proposition_expiree' => ['garage' => 'proposition_expiree'],
        'proposition_retiree' => ['client' => 'proposition_retiree'],
        'modifie_par_client' => ['client' => 'modifie', 'garage' => 'modifie_par_client'], // 10
        'annule_par_garage' => ['client' => 'annule'],                                    // 11
        'annule_par_client' => ['garage' => 'annule_par_client'],                         // 11
        'rappel' => ['client' => 'rappel'],                                               // 12
        'termine' => ['client' => 'termine'],                                             // 13
    ];

    public static function rendezVous(string $evenement, Appointment $rdv): void
    {
        $cibles = self::RENDEZ_VOUS[$evenement] ?? [];
        $rdv->loadMissing(['client', 'service', 'vehicle', 'propositionEnAttente']);

        if (isset($cibles['client']) && $rdv->client && ! $rdv->client->trashed()) {
            self::auClient($rdv->client, new AvisClient($cibles['client'], $rdv));
        }

        if (isset($cibles['garage'])) {
            self::auGarage('rendez_vous', new AvisGarage($cibles['garage'], $rdv));
        }
    }

    public static function auClient(Client $client, Notification $avis): void
    {
        self::apres(fn () => $client->notify($avis), 'client '.$client->ref);
    }

    /** Le personnel qui a ce droit (le propriétaire l'a toujours) ; `null` = le propriétaire seulement. */
    public static function auGarage(?string $droit, Notification $avis): void
    {
        if ($avis instanceof AvisBase) {
            $avis->droit = $droit;
        }

        self::apres(fn () => Envoi::send(self::personnel($droit), $avis), 'garage '.($droit ?? 'propriétaire'));
    }

    /** Une adresse sans compte (un visiteur qui a envoyé une demande). */
    public static function aLAdresse(string $courriel, Notification $avis): void
    {
        self::apres(fn () => Envoi::route('mail', $courriel)->notify($avis), 'visiteur');
    }

    /** @return Collection<int, User> */
    public static function personnel(?string $droit): Collection
    {
        return User::query()->where('is_active', true)->whereNotNull('joined_at')->get()
            ->filter(fn (User $u) => $droit === null ? $u->role === Role::Proprietaire : Gate::forUser($u)->allows($droit))
            ->values();
    }

    private static function apres(callable $envoi, string $pour): void
    {
        defer(function () use ($envoi, $pour) {
            try {
                $envoi();
            } catch (Throwable $erreur) {
                Log::error('Avis non parti', ['pour' => $pour, 'erreur' => Porte::sansCourriel($erreur->getMessage())]);
            }
        });
    }
}
