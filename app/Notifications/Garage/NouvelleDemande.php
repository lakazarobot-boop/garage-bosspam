<?php

namespace App\Notifications\Garage;

use App\Models\ServiceRequest;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;

/** N° 1 : une demande d'un visiteur attend le garage (droit « Demandes et rendez-vous »). */
class NouvelleDemande extends AvisBase
{
    public function __construct(public readonly ServiceRequest $demande) {}

    protected function contenu(object $notifiable): array
    {
        $d = $this->demande;
        $texte = G::texte($d->nomComplet()).' ('.G::texte($d->city).') demande : '.G::texte($d->service?->name ?? 'une soumission').'.';
        $lien = route('garage.demandes.show', $d);

        return [
            'sujet' => 'Nouvelle demande du site', 'salutation' => 'Bonjour,',
            'lignes' => [$texte], 'bouton' => ['Ouvrir la demande', $lien],
            'titre' => 'Nouvelle demande du site', 'texte' => str_replace('\\', '', $texte), 'lien' => $lien,
            'cles' => ['demande' => $d->ref],
        ];
    }
}
