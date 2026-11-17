<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * L'horaire choisi par le garage sort des règles des clients (jour fermé, hors des heures, période bloquée, service
 * suspendu). Le garage peut passer outre en cochant « je confirme » (décision du créateur, 2026-11-17).
 */
class HorsRegles extends RuntimeException
{
    /** @param  list<string>  $alertes */
    public function __construct(public readonly array $alertes)
    {
        parent::__construct('À confirmer : '.implode(' ', $alertes));
    }
}
