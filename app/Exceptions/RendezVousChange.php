<?php

namespace App\Exceptions;

/**
 * Le rendez-vous a changé entre l'affichage et l'envoi (le client l'a modifié, a répondu à une proposition, ou un
 * collègue l'a traité) : on n'écrit rien par-dessus une version que la personne n'a pas vue (revue Pat, étape 4, P2).
 */
class RendezVousChange extends TransitionInterdite
{
    public function __construct()
    {
        parent::__construct('Ce rendez-vous a changé pendant que vous le regardiez (le client l\'a peut-être modifié) : relisez-le, puis recommencez.');
    }
}
