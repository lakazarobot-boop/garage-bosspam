<?php

namespace App\Support;

/**
 * Taux de taxe saisi en pour cent → millièmes de pour cent (« 9,975 » → 9975), pour ne stocker
 * que des entiers et calculer sans erreur d'arrondi.
 */
final class Taux
{
    public static function versMilliemes(mixed $saisie): ?int
    {
        if (! is_string($saisie) && ! is_int($saisie)) {
            return null;
        }

        $texte = str_replace([' ', "\u{00A0}", '%'], '', trim((string) $saisie));
        $texte = str_replace(',', '.', $texte);

        if (! preg_match('/^(\d{1,2})(?:\.(\d{1,3}))?$/', $texte, $parties)) {
            return null;
        }

        return (int) $parties[1] * 1000 + (int) str_pad($parties[2] ?? '0', 3, '0');
    }

    /** 9975 → « 9,975 » ; 5000 → « 5 » (pour remplir un champ). */
    public static function versSaisie(int $milliemes): string
    {
        $texte = number_format($milliemes / 1000, 3, ',', '');

        return rtrim(rtrim($texte, '0'), ',');
    }
}
