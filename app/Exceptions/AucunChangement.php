<?php

namespace App\Exceptions;

use RuntimeException;

/** Une « modification » qui ne change rien ne doit pas retirer la confirmation du rendez-vous (revue Pat, étape 3). */
class AucunChangement extends RuntimeException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'Aucun changement : votre rendez-vous reste tel quel.');
    }
}
