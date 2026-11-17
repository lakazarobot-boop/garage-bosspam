<?php

namespace App\Notifications\Client;

use App\Models\Client;
use App\Notifications\Gabarit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Courriel n° 15 (modélisation § 7) : mot de passe oublié, côté client. */
class ReinitialisationMotDePasseClient extends Notification
{
    public function __construct(private readonly string $jeton) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Client $client): MailMessage
    {
        $minutes = config('auth.passwords.clients.expire');

        return Gabarit::message('Choisir un nouveau mot de passe', 'Bonjour '.Gabarit::texte($client->first_name).',')
            ->line('Vous avez demandé à changer le mot de passe de votre espace client.')
            ->action('Choisir un nouveau mot de passe', route('client.mot-de-passe.reinitialiser', $this->jeton))
            ->line('Ce lien n\'est valide que '.$minutes.' minutes et ne sert qu\'une fois.')
            ->line('Vous n\'avez rien demandé ? Ignorez ce courriel : votre mot de passe ne change pas.');
    }
}
