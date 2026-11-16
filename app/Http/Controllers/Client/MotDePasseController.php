<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActionJournal;
use App\Enums\StatutClient;
use App\Http\Controllers\Auth\MotDePasseOublieController;
use App\Models\Client;
use App\Support\Journal;
use Illuminate\Contracts\Auth\CanResetPassword;

/**
 * Mot de passe oublié du client. Un compte en attente d'activation n'a pas de mot de passe :
 * il doit utiliser son code (page « Activer mon compte »).
 */
class MotDePasseController extends MotDePasseOublieController
{
    protected function broker(): string
    {
        return 'clients';
    }

    protected function conditions(): array
    {
        return ['status' => StatutClient::Actif->value];
    }

    protected function routes(): array
    {
        return [
            'action_demande' => 'client.mot-de-passe.envoyer',
            'action_nouveau' => 'client.mot-de-passe.enregistrer',
            'connexion' => 'client.connexion',
        ];
    }

    protected function espace(): string
    {
        return 'de votre espace client';
    }

    protected function apresReinitialisation(CanResetPassword $compte): void
    {
        /** @var Client $compte */
        $compte->noterActivite();
        Journal::consigner(null, ActionJournal::ClientMotDePasseReinitialise, $compte);
    }
}
