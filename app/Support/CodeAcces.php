<?php

namespace App\Support;

/**
 * Code unique d'activation d'un compte client (modélisation § 4.4, D4, D16).
 *
 * - Format affiché : BP-XXXX-XXXX, 8 caractères de l'alphabet de Crockford (≈ 1 100 milliards de codes).
 * - Saisie tolérante : minuscules, espaces et tirets ignorés ; O lu comme 0, I et L lus comme 1 ;
 *   le préfixe « BP » est facultatif.
 * - Stockage : une EMPREINTE (HMAC avec la clé de l'application) pour retrouver le client, jamais le
 *   code en clair. ⚠️ Changer APP_KEY rend toutes les empreintes caduques : il faut alors régénérer
 *   les codes non utilisés.
 */
final class CodeAcces
{
    public const PREFIXE = 'BP';

    public const LONGUEUR = 8;

    public static function generer(): string
    {
        return self::formater(ReferencePublique::aleatoire(self::LONGUEUR));
    }

    /** « 7K2M9QXA » → « BP-7K2M-9QXA ». */
    public static function formater(string $caracteres): string
    {
        return self::PREFIXE.'-'.substr($caracteres, 0, 4).'-'.substr($caracteres, 4, 4);
    }

    /**
     * Ramène une saisie aux 8 caractères du code, ou null si elle ne peut pas être un code.
     * « bp 7k2m-9qxa » → « 7K2M9QXA » ; « BP-7K2M-9QXO » → « 7K2M9QX0 ».
     */
    public static function normaliser(?string $saisie): ?string
    {
        $texte = strtoupper((string) preg_replace('/[\s\-_.]+/u', '', (string) $saisie));

        // Le préfixe se reconnaît à la longueur : 10 caractères commençant par BP.
        if (strlen($texte) === self::LONGUEUR + strlen(self::PREFIXE) && str_starts_with($texte, self::PREFIXE)) {
            $texte = substr($texte, strlen(self::PREFIXE));
        }

        $texte = strtr($texte, ['O' => '0', 'I' => '1', 'L' => '1']);

        if (strlen($texte) !== self::LONGUEUR || strspn($texte, ReferencePublique::ALPHABET) !== self::LONGUEUR) {
            return null;
        }

        return $texte;
    }

    /** Empreinte d'un code déjà normalisé : c'est elle seule que la base garde pour la recherche. */
    public static function empreinte(string $codeNormalise): string
    {
        return hash_hmac('sha256', 'code-acces|'.$codeNormalise, (string) config('app.key'));
    }
}
