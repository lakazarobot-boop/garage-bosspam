<?php

namespace App\Notifications\Garage;

use App\Models\Client;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;

/** Loi 25 : un client demande la suppression de son compte — au propriétaire (responsable des renseignements). */
class SuppressionDemandee extends AvisBase
{
    public function __construct(public readonly Client $client) {}

    protected function contenu(object $notifiable): array
    {
        $limite = Format::date($this->client->deletion_requested_at?->copy()->addDays(30));
        $aVenir = $this->client->appointments()->aVenir()->count();
        $texte = G::texte($this->client->nomComplet()).' demande la suppression de son compte. À faire au plus tard le '.$limite.' (Loi 25 : 30 jours) ; sinon, la suppression se fera d\'elle-même ce jour-là.'
            .($aVenir > 0 ? ' '.($aVenir > 1 ? "Ses {$aVenir} rendez-vous à venir quitteront" : 'Son rendez-vous à venir quittera').' le calendrier avec le compte s\'ils ont lieu après.' : '');
        $lien = route('garage.clients.show', $this->client);

        return ['sujet' => 'Demande de suppression de compte', 'salutation' => 'Bonjour,', 'lignes' => [$texte],
            'bouton' => ['Ouvrir la fiche du client', $lien], 'titre' => 'Suppression de compte demandée',
            'texte' => str_replace('\\', '', $texte), 'lien' => $lien, 'cles' => ['client_ref' => $this->client->ref]];
    }
}
