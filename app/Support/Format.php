<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Formats québécois (cahier § 7) : « lundi 16 novembre 2026 », « 14 h 30 ».
 */
final class Format
{
    public static function date(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->locale('fr_CA')->isoFormat('dddd D MMMM YYYY') : '—';
    }

    public static function dateCourte(?CarbonInterface $date): string
    {
        return $date ? $date->copy()->locale('fr_CA')->isoFormat('D MMM YYYY') : '—';
    }

    public static function heure(?CarbonInterface $date): string
    {
        return $date ? $date->format('G \h i') : '—';
    }

    public static function dateHeure(?CarbonInterface $date): string
    {
        return $date ? self::date($date).', '.self::heure($date) : '—';
    }

    /** « 514-555-0123 » → « +15145550123 » pour un lien tel: */
    public static function lienTelephone(?string $telephone): string
    {
        $chiffres = preg_replace('/\D+/', '', (string) $telephone);

        return '+'.(strlen($chiffres) === 10 ? '1'.$chiffres : $chiffres);
    }
}
