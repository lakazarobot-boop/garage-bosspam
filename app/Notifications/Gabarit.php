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
        // En démo, le sujet le dit : ces courriels arrivent tous dans une seule boîte (config garage.demo.courriels_vers).
        $message = (new MailMessage)
            ->subject((app()->environment('demo') ? '[Démo] ' : '').$sujet.' — '.reglage('garage.nom'));

        // Les réponses vont à la boîte du garage (réglage), même si l'expéditeur technique est une autre adresse.
        if (filter_var(reglage('garage.courriel'), FILTER_VALIDATE_EMAIL)) {
            $message->replyTo(reglage('garage.courriel'), reglage('garage.nom'));
        }

        return $message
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
