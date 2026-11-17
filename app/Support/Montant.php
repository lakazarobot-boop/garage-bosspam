<?php

namespace App\Support;

/**
 * Saisie d'un montant en dollars → cents (modélisation § 2.3 : montants en cents).
 * Accepte « 60 », « 60,5 », « 60,50 $ », « 1 250,00 », « 1250.00 ». Rend null si la saisie n'est pas un montant.
 */
final class Montant
{
    public static function versCents(mixed $saisie): ?int
    {
        if (is_int($saisie)) {
            return $saisie >= 0 ? $saisie * 100 : null;
        }

        if (! is_string($saisie)) {
            return null;
        }

        $texte = str_replace([' ', "\u{00A0}", "\u{202F}", '$'], '', trim($saisie));

        // Les deux séparateurs : le dernier est celui des décimales, l'autre sépare les milliers.
        if (str_contains($texte, ',') && str_contains($texte, '.')) {
            $decimal = strrpos($texte, ',') > strrpos($texte, '.') ? ',' : '.';
            $texte = str_replace($decimal === ',' ? '.' : ',', '', $texte);
        }

        $texte = str_replace(',', '.', $texte);

        if (! preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $texte, $parties)) {
            return null;
        }

        return (int) $parties[1] * 100 + (int) str_pad($parties[2] ?? '0', 2, '0');
    }

    /** 6000 → « 60,00 » (pour remplir un champ de formulaire). */
    public static function versSaisie(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, ',', '');
    }
}
