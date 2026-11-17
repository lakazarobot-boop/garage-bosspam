<?php

namespace App\Notifications\Garage;

use App\Models\User;
use App\Notifications\Gabarit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Courriel n° 15 (modélisation § 7) : mot de passe oublié, côté personnel du garage. */
class ReinitialisationMotDePasseGarage extends Notification
{
    public function __construct(private readonly string $jeton) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $utilisateur): MailMessage
    {
        $minutes = config('auth.passwords.users.expire');

        return Gabarit::message('Choisir un nouveau mot de passe', 'Bonjour '.Gabarit::texte($utilisateur->prenom()).',')
            ->line('Vous avez demandé à changer le mot de passe de votre accès au tableau de bord du garage.')
            ->action('Choisir un nouveau mot de passe', route('garage.mot-de-passe.reinitialiser', $this->jeton))
            ->line('Ce lien n\'est valide que '.$minutes.' minutes et ne sert qu\'une fois.')
            ->line('Vous n\'avez rien demandé ? Ignorez ce courriel et prévenez le propriétaire du garage.');
    }
}
