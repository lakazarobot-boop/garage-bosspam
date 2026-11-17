<?php

namespace App\Exceptions;

/** Le verrou du calendrier n'a pas pu être obtenu à temps : même traitement qu'un créneau pris, message propre. */
class CalendrierOccupe extends CreneauPris
{
    public function __construct()
    {
        \RuntimeException::__construct('Le calendrier est très sollicité en ce moment : choisissez votre heure de nouveau.');
    }
}
