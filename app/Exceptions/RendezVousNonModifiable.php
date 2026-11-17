<?php

namespace App\Exceptions;

use RuntimeException;

/** Le client ne peut plus modifier ni annuler ce rendez-vous lui-même (D8 : délai dépassé, ou statut). */
class RendezVousNonModifiable extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ce rendez-vous ne peut plus être changé en ligne : appelez le garage au '.reglage('garage.telephone').'.');
    }
}
