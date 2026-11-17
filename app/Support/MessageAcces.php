<?php

namespace App\Support;

use App\Models\Client;

/**
 * Texte « Copier le message » (cahier M3) : à coller dans un texto ou une messagerie par le garage.
 * Court, sans lien piégé : l'adresse est celle de la page d'activation, jamais avec le code dedans.
 */
final class MessageAcces
{
    public static function texte(Client $client, string $code): string
    {
        return 'Bonjour '.$client->first_name.', voici votre code pour activer votre espace client '
            .reglage('garage.nom').' : '.$code."\n\n"
            .'1. Allez sur '.route('client.activer')."\n"
            .'2. Entrez le code, confirmez votre courriel, puis choisissez votre mot de passe.'."\n\n"
            .'Le code ne sert qu\'une fois. Une question ? '.reglage('garage.telephone');
    }
}
