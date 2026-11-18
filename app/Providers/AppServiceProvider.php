<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\Appointment;
use App\Models\Attachment;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Reglages;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Réglages du garage : relus une fois par requête (et entre deux tâches de file d'attente).
        $this->app->scoped(Reglages::class);
    }

    public function boot(): void
    {
        $this->definirLesDroits();

        // Hors poste local, toute adresse produite par l'application (courriels compris) part d'APP_URL,
        // jamais de l'en-tête Host de la requête (revue Pat, 2026-11-16).
        if (! $this->app->isLocal()) {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme((string) parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https');
        }

        // Démo : tous les courriels vont à une seule boîte (les comptes de démo ont des adresses fictives). Jamais en
        // production, même si la variable y était réglée par erreur.
        if (filled(config('garage.demo.courriels_vers')) && ! $this->app->isProduction()) {
            Mail::alwaysTo((string) config('garage.demo.courriels_vers'));
        }

        // Alias courts dans les colonnes polymorphes (journal, avis) : jamais un nom de classe en base.
        // Mots de passe : 10 caractères au moins (modélisation § 4.4), pour le personnel comme pour les clients.
        Password::defaults(fn () => Password::min(10));

        // Formulaires qui envoient un courriel ou testent un jeton : 10 envois par 15 minutes et par adresse IP.
        RateLimiter::for('formulaires-sensibles', fn (Request $request) => Limit::perMinutes(15, 10)->by($request->ip()));

        Paginator::defaultView('pagination.garage');
        Paginator::defaultSimpleView('pagination.garage');

        Relation::enforceMorphMap([
            'client' => Client::class,
            'user' => User::class,
            'service' => Service::class,
            'fermeture' => BlockedPeriod::class,
            'vehicule' => Vehicle::class,
            'rendez_vous' => Appointment::class,
            'demande' => ServiceRequest::class,
            'piece_jointe' => Attachment::class,
        ]);
    }

    /**
     * Une capacité `Gate` par droit cochable (modélisation § 5), « fermetures » (Paramètres OU Calendrier),
     * plus deux capacités réservées au propriétaire. Toute autre personne (client, visiteur) est refusée.
     */
    private function definirLesDroits(): void
    {
        foreach (Permission::cases() as $permission) {
            Gate::define(
                $permission->value,
                fn ($utilisateur) => $utilisateur instanceof User && $utilisateur->aLeDroit($permission),
            );
        }

        $proprietaireSeulement = fn ($utilisateur) => $utilisateur instanceof User
            && $utilisateur->is_active
            && $utilisateur->estProprietaire();

        // Bloquer une période : depuis les paramètres (M10) ou depuis le calendrier (modélisation § 5).
        Gate::define('fermetures', fn ($utilisateur) => $utilisateur instanceof User
            && ($utilisateur->aLeDroit(Permission::Parametres) || $utilisateur->aLeDroit(Permission::Calendrier)));

        Gate::define('employes', $proprietaireSeulement);
        Gate::define('journal', $proprietaireSeulement);
    }
}
