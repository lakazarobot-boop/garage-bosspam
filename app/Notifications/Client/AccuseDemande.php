<?php

namespace App\Notifications\Client;

use App\Models\ServiceRequest;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;

/**
 * N° 1 : accusé de réception au VISITEUR qui a envoyé une demande depuis le site (courriel seulement). L'adresse n'est
 * pas vérifiée : le courriel ne reprend AUCUN texte saisi (ni prénom, ni message), sinon n'importe qui pourrait faire
 * envoyer par le garage un texte de son choix à n'importe quelle adresse (revue Pat, étape 6, D14).
 */
class AccuseDemande extends AvisBase
{
    public function __construct(public readonly ServiceRequest $demande) {}

    protected function cloche(): bool
    {
        return false;
    }

    protected function contenu(object $notifiable): array
    {
        $texte = 'Nous avons bien reçu votre demande ('.G::texte($this->demande->service?->name ?? 'soumission').'). Le garage vous rappelle ou vous écrit sous peu.';

        return [
            'sujet' => 'Demande reçue',
            'salutation' => 'Bonjour,',
            'lignes' => [$texte, 'Pressé ? Appelez le '.G::texte(reglage('garage.telephone')).'.', 'Référence de votre demande : '.$this->demande->ref.'.'],
            'bouton' => null,
            'titre' => 'Demande reçue',
            'texte' => $texte,
            'lien' => null,
        ];
    }
}
