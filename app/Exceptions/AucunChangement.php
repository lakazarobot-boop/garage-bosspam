<?php

namespace App\Exceptions;

use RuntimeException;

/** Une « modification » qui ne change rien ne doit pas retirer la confirmation du rendez-vous (revue Pat, étape 3). */
class AucunChangement extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Aucun changement : votre rendez-vous reste tel quel.');
    }
}
