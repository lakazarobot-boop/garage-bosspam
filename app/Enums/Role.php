<?php

namespace App\Enums;

enum Role: string
{
    case Proprietaire = 'owner';
    case Employe = 'employee';

    public function libelle(): string
    {
        return match ($this) {
            self::Proprietaire => 'Propriétaire',
            self::Employe => 'Employé',
        };
    }
}
