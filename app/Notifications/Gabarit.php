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
            ->salutation("À bientôt,\n\n".self::texte(reglage('garage.nom')).' · '.self::texte(reglage('garage.telephone')));
    }

    /**
     * Valeur saisie (nom du garage, prénom d'un client, nom d'un employé) prête à entrer dans un courriel :
     * Blade échappe le HTML, pas le Markdown. Sans cela, « Garage [Payez ici](https://…) » deviendrait un vrai
     * lien dans un courriel authentique du garage (revue Pat, étape 2).
     */
    public static function texte(?string $valeur): string
    {
        return (string) preg_replace('/([\\`*_\[\]<>()#!|~])/u', '\\\\$1', (string) $valeur);
    }
}
