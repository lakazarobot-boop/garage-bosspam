<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Le client a déjà le nombre maximal de rendez-vous à venir pris en ligne (réglage `rdv.plafond_a_venir`, 3 par
 * défaut ; décision du créateur du 2026-11-17). Le garage, lui, peut toujours en ajouter.
 */
class PlafondAtteint extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(self::phrase());
    }

    public static function phrase(): string
    {
        $plafond = (int) reglage('rdv.plafond_a_venir');

        return ($plafond === 1 ? 'Vous avez déjà un rendez-vous à venir' : "Vous avez déjà {$plafond} rendez-vous à venir")
            .' : c\'est le maximum en ligne. Pour en prendre un autre, appelez le garage au '.reglage('garage.telephone')
            .', ou annulez-en un.';
    }
}
