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

    /** 6000 → « 60,00 $ » ; 125000 → « 1 250,00 $ » (espaces insécables, cahier § 7). */
    public static function montant(?int $cents): string
    {
        if ($cents === null) {
            return '—';
        }

        return number_format($cents / 100, 2, ',', "\u{00A0}")."\u{00A0}$";
    }

    /** 45 → « 45 min » ; 60 → « 1 h » ; 90 → « 1 h 30 ». */
    public static function duree(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes.' min';
        }

        $reste = $minutes % 60;

        return intdiv($minutes, 60).' h'.($reste ? ' '.str_pad((string) $reste, 2, '0', STR_PAD_LEFT) : '');
    }

    /** Heure d'un rendez-vous : « 8 h », « 13 h 30 ». */
    public static function heureRonde(?CarbonInterface $date): string
    {
        return $date ? self::heureCourte($date->format('H:i')) : '—';
    }

    /** « 08:00 » → « 8 h » ; « 13:30:00 » → « 13 h 30 ». */
    public static function heureCourte(string $heure): string
    {
        [$h, $m] = array_map('intval', explode(':', $heure) + [1 => 0]);

        return $h.' h'.($m ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }

    /** Millièmes de pour cent → « 9,975 % », « 5 % ». */
    public static function taux(int $milliemes): string
    {
        return Taux::versSaisie($milliemes)."\u{00A0}%";
    }
}
