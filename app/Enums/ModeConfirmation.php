<?php

namespace App\Enums;

/** Mode de confirmation d'un rendez-vous, service par service (D7, règle de juin). */
enum ModeConfirmation: string
{
    case Automatique = 'auto';
    case Manuelle = 'manuelle';

    public function libelle(): string
    {
        return match ($this) {
            self::Automatique => 'Confirmé automatiquement',
            self::Manuelle => 'À valider par le garage',
        };
    }

    public function aide(): string
    {
        return match ($this) {
            self::Automatique => 'Le rendez-vous est confirmé dès que le client l\'envoie.',
            self::Manuelle => 'Le rendez-vous reste en attente jusqu\'à ce que vous l\'acceptiez.',
        };
    }
}
