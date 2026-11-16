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
        // Un employé invité qui n'a jamais rejoint passe par son invitation (7 jours), jamais par ici :
        // sinon le délai de l'invitation ne bornerait rien (revue Pat, 2026-11-16).
        return ['is_active' => true, 'joined_at' => fn ($requete) => $requete->whereNotNull('joined_at')];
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
        Journal::consigner($compte, ActionJournal::PersonnelMotDePasseReinitialise, $compte);
    }
}
