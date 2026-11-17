<?php

namespace App\Enums;

enum SaisonPneus: string
{
    case Ete = 'ete';
    case Hiver = 'hiver';
    case QuatreSaisons = 'quatre_saisons';

    public function libelle(): string
    {
        return match ($this) {
            self::Ete => 'Pneus d\'été',
            self::Hiver => 'Pneus d\'hiver',
            self::QuatreSaisons => 'Pneus quatre saisons',
        };
    }
}
