<?php

namespace App\Exceptions;

use RuntimeException;

/** L'action demandée n'est pas prévue pour le statut actuel du rendez-vous (modélisation § 3), ou plus possible. */
class TransitionInterdite extends RuntimeException
{
    public function __construct(?string $message = null)
    {
        parent::__construct($message ?? 'Cette action n\'est plus possible pour ce rendez-vous : la page a peut-être changé entre-temps.');
    }
}
