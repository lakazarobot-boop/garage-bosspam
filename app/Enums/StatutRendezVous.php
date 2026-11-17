<?php

namespace App\Enums;

/** Les 7 statuts d'un rendez-vous (modélisation § 3). */
enum StatutRendezVous: string
{
    case EnAttente = 'en_attente';
    case Confirme = 'confirme';
    case Proposition = 'proposition';
    case Termine = 'termine';
    case Annule = 'annule';
    case Refuse = 'refuse';
    case Absent = 'absent';

    /** @return list<self> statuts qui retiennent un créneau (§ 3) */
    public static function quiRetiennent(): array
    {
        return [self::EnAttente, self::Confirme, self::Proposition];
    }

    public function retientUnCreneau(): bool
    {
        return in_array($this, self::quiRetiennent(), true);
    }

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Confirme => 'Confirmé',
            self::Proposition => 'Autre date proposée',
            self::Termine => 'Terminé',
            self::Annule => 'Annulé',
            self::Refuse => 'Refusé',
            self::Absent => 'Absent',
        };
    }

    /** Jetons de couleur de la charte (fond, texte) et icône : jamais la couleur seule. */
    public function pastille(): array
    {
        return match ($this) {
            self::EnAttente => ['bg-attente-fond', 'text-attente', 'hourglass'],
            self::Confirme => ['bg-confirme-fond', 'text-confirme', 'circle-check'],
            self::Proposition => ['bg-proposition-fond', 'text-proposition', 'calendar-range'],
            self::Termine => ['bg-termine-fond', 'text-termine', 'check'],
            self::Annule, self::Refuse => ['bg-refuse-fond', 'text-refuse', 'x'],
            self::Absent => ['bg-termine-fond', 'text-termine', 'user-x'],
        };
    }
}
