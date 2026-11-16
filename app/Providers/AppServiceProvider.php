<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->definirLesDroits();
    }

    /**
     * Une capacité `Gate` par droit cochable (modélisation § 5), plus deux capacités
     * réservées au propriétaire. Toute autre personne (client, visiteur) est refusée.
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

        Gate::define('employes', $proprietaireSeulement);
        Gate::define('journal', $proprietaireSeulement);
    }
}
