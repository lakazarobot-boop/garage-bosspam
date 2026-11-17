<?php

namespace App\Notifications\Client;

use App\Models\Client;
use App\Notifications\Gabarit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Courriel n° 2 (modélisation § 7) : le garage envoie au client son code d'activation.
 * Le code n'est PAS mis dans l'adresse du lien : il ne doit pas finir dans un historique ou un journal.
 */
class AccesClient extends Notification
{
    public function __construct(private readonly string $code) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Client $client): MailMessage
    {
        return Gabarit::message('Votre code pour activer votre espace client', 'Bonjour '.Gabarit::texte($client->first_name).',')
            ->line(Gabarit::texte(reglage('garage.nom')).' a ouvert votre espace client. Vous pourrez y suivre l\'entretien de vos véhicules et prendre vos rendez-vous en ligne.')
            ->line('Votre code d\'activation : **'.$this->code.'**')
            ->action('Activer mon compte', route('client.activer'))
            ->line('Sur cette page, entrez le code, confirmez votre courriel, puis choisissez votre mot de passe. Le code ne sert qu\'une seule fois.')
            ->line('Vous n\'attendiez pas ce message ? Ignorez-le, ou appelez-nous au '.Gabarit::texte(reglage('garage.telephone')).'.');
    }
}
