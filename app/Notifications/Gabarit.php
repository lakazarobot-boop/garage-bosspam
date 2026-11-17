<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Base commune des courriels (modélisation § 7) : français, signature du garage, téléphone.
 * Courriels transactionnels seulement (LCAP) : aucun contenu promotionnel.
 */
final class Gabarit
{
    public static function message(string $sujet, string $salutation): MailMessage
    {
        return (new MailMessage)
            ->subject($sujet.' — '.reglage('garage.nom'))
            ->greeting($salutation)
            ->salutation("À bientôt,\n\n".reglage('garage.nom').' · '.reglage('garage.telephone'));
    }
}
