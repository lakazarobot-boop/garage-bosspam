<?php

namespace App\Notifications\Garage;

use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;

/**
 * Un compte supprimé à la demande du client (Loi 25) avait des rendez-vous à venir : ils quittent le calendrier avec
 * lui, et le garage le sait (revue Pat, étape 6, D9). Ni nom ni coordonnée : la référence du compte détruit, les
 * dates et les services seulement.
 */
class RendezVousRetires extends AvisBase
{
    /** @param  list<string>  $rendezVous  « mercredi 18 novembre 2026, 10 h (Changement d'huile) » */
    public function __construct(public readonly string $refClient, public readonly array $rendezVous) {}

    protected function contenu(object $notifiable): array
    {
        $liste = implode(' ; ', array_map(fn (string $r) => G::texte($r), $this->rendezVous));
        $texte = 'Le compte '.$this->refClient.' a été supprimé à la demande du client (Loi 25). '
            .(count($this->rendezVous) > 1 ? 'Ses rendez-vous à venir ont quitté' : 'Son rendez-vous à venir a quitté').' le calendrier : '.$liste.'.';
        $lien = route('garage.calendrier');

        return ['sujet' => 'Compte supprimé : rendez-vous retiré du calendrier', 'salutation' => 'Bonjour,', 'lignes' => [$texte],
            'bouton' => ['Ouvrir le calendrier', $lien], 'titre' => 'Rendez-vous retiré (compte supprimé)',
            'texte' => str_replace('\\', '', $texte), 'lien' => $lien];
    }
}
