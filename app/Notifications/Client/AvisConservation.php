<?php

namespace App\Notifications\Client;

use App\Models\Client;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;

/** § 7.1 : 35 mois sans activité → le compte sera détruit dans 30 jours, sauf si le client se connecte. */
class AvisConservation extends AvisBase
{
    public function __construct(public readonly Client $client) {}

    protected function cloche(): bool
    {
        return false;
    }

    protected function contenu(object $notifiable): array
    {
        $date = Format::date(now()->addDays(30));
        $texte = 'Votre espace client n\'a servi à rien depuis près de trois ans. Comme le prévoit notre politique de confidentialité, il sera supprimé le **'.$date.'**, avec vos véhicules, vos rendez-vous et vos photos.';

        return [
            'sujet' => 'Votre espace client sera supprimé dans 30 jours',
            'salutation' => 'Bonjour '.G::texte($this->client->first_name).',',
            'lignes' => [$texte, 'Pour le garder, il suffit de vous connecter avant cette date. Pour qu\'il soit supprimé, vous n\'avez rien à faire.'],
            'bouton' => ['Me connecter', route('client.connexion')],
            'titre' => 'Suppression dans 30 jours', 'texte' => strip_tags(str_replace('**', '', $texte)), 'lien' => route('client.connexion'),
        ];
    }
}
