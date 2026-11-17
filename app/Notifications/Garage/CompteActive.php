<?php

namespace App\Notifications\Garage;

use App\Models\Client;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;

/** N° 3 : un client a activé son compte — cloche seulement (droit « Clients »). */
class CompteActive extends AvisBase
{
    public function __construct(public readonly Client $client) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    protected function contenu(object $notifiable): array
    {
        $texte = G::texte($this->client->nomComplet()).' a activé son espace client.';
        $lien = route('garage.clients.show', $this->client);

        return ['sujet' => 'Compte activé', 'salutation' => 'Bonjour,', 'lignes' => [$texte], 'bouton' => null,
            'titre' => 'Compte activé', 'texte' => str_replace('\\', '', $texte), 'lien' => $lien, 'cles' => ['client_ref' => $this->client->ref]];
    }
}
