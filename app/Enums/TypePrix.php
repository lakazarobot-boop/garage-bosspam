<?php

namespace App\Enums;

/** Type de prix d'un service (cahier M9). */
enum TypePrix: string
{
    case Fixe = 'fixe';
    case APartirDe = 'a_partir_de';
    case SurSoumission = 'sur_soumission';

    public function libelle(): string
    {
        return match ($this) {
            self::Fixe => 'Prix fixe',
            self::APartirDe => 'À partir de',
            self::SurSoumission => 'Sur soumission',
        };
    }

    public function aide(): string
    {
        return match ($this) {
            self::Fixe => 'Le même montant pour tous les véhicules.',
            self::APartirDe => 'Un montant minimal ; le prix final dépend du véhicule.',
            self::SurSoumission => 'Aucun montant : vous donnez le prix après avoir vu le véhicule.',
        };
    }

    public function demandeUnMontant(): bool
    {
        return $this !== self::SurSoumission;
    }
}
