<?php

namespace App\Enums;

/** État de la vidange d'un véhicule (modélisation § 4.3, règles de juin). */
enum EtatVidange: string
{
    case AJour = 'a_jour';
    case BientotDu = 'bientot_du';
    case Requis = 'requis';
    case ARenseigner = 'a_renseigner';

    public function libelle(): string
    {
        return match ($this) {
            self::AJour => 'À jour',
            self::BientotDu => 'Bientôt dû',
            self::Requis => 'Entretien requis',
            self::ARenseigner => 'À renseigner',
        };
    }

    public function pastille(): array
    {
        return match ($this) {
            self::AJour => ['bg-confirme-fond', 'text-confirme', 'circle-check'],
            self::BientotDu => ['bg-attente-fond', 'text-attente', 'gauge'],
            self::Requis => ['bg-refuse-fond', 'text-refuse', 'circle-alert'],
            self::ARenseigner => ['bg-termine-fond', 'text-termine', 'info'],
        };
    }
}
