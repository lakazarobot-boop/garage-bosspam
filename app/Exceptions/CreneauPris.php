<?php

namespace App\Exceptions;

use RuntimeException;

/** Le créneau visé n'est plus libre au moment d'écrire (modélisation § 4.1, point 5). */
class CreneauPris extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ce créneau vient d\'être pris. Choisissez-en un autre.');
    }
}
