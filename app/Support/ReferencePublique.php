<?php

namespace App\Support;

/**
 * Références publiques (CL-, VH-, RDV-, DEM-) : on n'expose jamais l'identifiant numérique
 * de la base dans une adresse ou un courriel (modélisation § 2.3, leçon Nethairu).
 * Alphabet de Crockford : chiffres et lettres sans I, L, O, U (aucune confusion à la lecture).
 */
final class ReferencePublique
{
    public const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

    public static function generer(string $prefixe, int $longueur = 6): string
    {
        return $prefixe.'-'.self::aleatoire($longueur);
    }

    public static function aleatoire(int $longueur): string
    {
        $resultat = '';
        $max = strlen(self::ALPHABET) - 1;

        for ($i = 0; $i < $longueur; $i++) {
            $resultat .= self::ALPHABET[random_int(0, $max)];
        }

        return $resultat;
    }
}
