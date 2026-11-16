<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Auth\MotDePasseOublieController;
use App\Models\User;
use App\Support\Journal;
use Illuminate\Contracts\Auth\CanResetPassword;

/** Mot de passe oublié du personnel du garage (comptes actifs seulement). */
class MotDePasseController extends MotDePasseOublieController
{
    protected function broker(): string
    {
        return 'users';
    }

    protected function conditions(): array
    {
        return ['is_active' => true];
    }

    protected function routes(): array
    {
        return [
            'action_demande' => 'garage.mot-de-passe.envoyer',
            'action_nouveau' => 'garage.mot-de-passe.enregistrer',
            'connexion' => 'garage.connexion',
        ];
    }

    protected function espace(): string
    {
        return 'du tableau de bord du garage';
    }

    protected function apresReinitialisation(CanResetPassword $compte): void
    {
        /** @var User $compte */
        if (! $compte->aRejoint()) {
            $compte->forceFill(['joined_at' => now()])->save(); // un employé invité qui passe par ici a rejoint
        }

        Journal::consigner($compte, ActionJournal::PersonnelMotDePasseReinitialise, $compte);
    }
}
