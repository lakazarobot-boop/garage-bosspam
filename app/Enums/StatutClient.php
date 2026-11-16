<?php

namespace App\Enums;

enum StatutClient: string
{
    case Invite = 'invite';       // créé par le garage, code pas encore utilisé
    case Actif = 'actif';         // compte activé par le client
    case Desactive = 'desactive'; // désactivé par le garage

    public function libelle(): string
    {
        return match ($this) {
            self::Invite => 'En attente d\'activation',
            self::Actif => 'Actif',
            self::Desactive => 'Désactivé',
        };
    }
}
