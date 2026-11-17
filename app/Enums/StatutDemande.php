<?php

namespace App\Enums;

/** Demande d'un visiteur (cahier M2, modélisation § 6.2). */
enum StatutDemande: string
{
    case Nouvelle = 'nouvelle';
    case Convertie = 'convertie';
    case Refusee = 'refusee';
    case Archivee = 'archivee';

    public function libelle(): string
    {
        return match ($this) {
            self::Nouvelle => 'Nouvelle',
            self::Convertie => 'Convertie en client',
            self::Refusee => 'Refusée',
            self::Archivee => 'Archivée',
        };
    }

    public function pastille(): array
    {
        return match ($this) {
            self::Nouvelle => ['bg-attente-fond', 'text-attente', 'inbox'],
            self::Convertie => ['bg-confirme-fond', 'text-confirme', 'user-check'],
            self::Refusee => ['bg-refuse-fond', 'text-refuse', 'x'],
            self::Archivee => ['bg-termine-fond', 'text-termine', 'check'],
        };
    }
}
