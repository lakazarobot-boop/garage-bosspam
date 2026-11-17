<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Une date « AAAA-MM-JJ » venue d'une adresse (préremplissage depuis le calendrier) : acceptée seulement si elle
 * existe vraiment (aller-retour exact : le 31 février et le mois 13 sont refusés, sans page 500). Revue Pat, étape 5, D3.
 */
final class DateSaisie
{
    public static function jour(mixed $saisie): ?Carbon
    {
        if (! is_string($saisie) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $saisie);

        return $date !== false && $date->format('Y-m-d') === $saisie ? $date : null;
    }

    /** « HH:MM » sur 24 h, sinon null. */
    public static function heure(mixed $saisie): ?string
    {
        return is_string($saisie) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $saisie) ? $saisie : null;
    }
}
