<?php

namespace App\Enums;

/** Zone d'une adresse d'intervention (D10, modélisation § 4.2). */
enum ZoneDeplacement: string
{
    case Ile = 'ile';
    case HorsIle = 'hors_ile';
    case AConfirmer = 'a_confirmer';

    public function libelle(): string
    {
        return match ($this) {
            self::Ile => 'Île de Montréal',
            self::HorsIle => 'Hors de l\'île',
            self::AConfirmer => 'Zone à confirmer',
        };
    }
}
