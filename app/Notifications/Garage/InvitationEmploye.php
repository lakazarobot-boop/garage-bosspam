<?php

namespace App\Notifications\Garage;

use App\Models\User;
use App\Notifications\Gabarit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Courriel n° 15 (modélisation § 7) : invitation d'un employé par le propriétaire (cahier M11). */
class InvitationEmploye extends Notification
{
    public function __construct(private readonly string $jeton, private readonly string $invitant) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $employe): MailMessage
    {
        $jours = (int) (config('auth.passwords.invitations.expire') / 60 / 24);

        return Gabarit::message('Votre accès au tableau de bord', 'Bonjour '.Gabarit::texte($employe->prenom()).',')
            ->line(Gabarit::texte($this->invitant).' vous invite à rejoindre le tableau de bord de '.Gabarit::texte(reglage('garage.nom')).' : clients, rendez-vous et calendrier, selon les droits qu\'il vous a donnés.')
            ->action('Choisir mon mot de passe', route('garage.invitation', $this->jeton))
            ->line('Ce lien est valide '.$jours.' jours et ne sert qu\'une fois. Passé ce délai, demandez une nouvelle invitation.');
    }
}
