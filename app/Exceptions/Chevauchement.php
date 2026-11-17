<?php

namespace App\Exceptions;

/**
 * L'horaire choisi par le GARAGE déborde sur un autre rendez-vous ou sur une date proposée en attente. Même pour
 * le garage, jamais deux rendez-vous à la fois (décision du créateur, 2026-11-17).
 */
class Chevauchement extends CreneauPris
{
    public function __construct(public readonly string $conflit)
    {
        \RuntimeException::__construct('Ce moment est déjà pris par '.$conflit.' : choisissez une autre heure.');
    }
}
