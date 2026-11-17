<?php

namespace App\Notifications\Client;

use App\Notifications\Gabarit;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Avis envoyé à l'ANCIENNE adresse quand le courriel d'un compte activé change, par le garage ou par le client
 * (décision du créateur, 2026-11-16, après la revue de l'étape 1) : si quelqu'un détourne le compte, son vrai
 * titulaire l'apprend. La nouvelle adresse n'est montrée que masquée.
 */
class CourrielRemplace extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $prenom,
        private readonly string $nouvelleAdresseMasquee,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return Gabarit::message('L\'adresse de votre espace client a changé', 'Bonjour '.Gabarit::texte($this->prenom).',')
            ->line('L\'adresse courriel de votre espace client vient d\'être remplacée par **'.Gabarit::texte($this->nouvelleAdresseMasquee).'**. Les prochains messages du garage iront à cette adresse.')
            ->line('Si vous êtes à l\'origine de ce changement, il n\'y a rien à faire.')
            ->line('Sinon, appelez-nous tout de suite au '.Gabarit::texte(reglage('garage.telephone')).' : nous bloquerons l\'accès à votre compte.');
    }
}
