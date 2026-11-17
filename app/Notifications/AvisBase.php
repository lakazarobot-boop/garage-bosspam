<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base des avis de l'étape 6 (modélisation § 7) : le même contenu va au courriel et à la cloche.
 * Canaux : un visiteur sans compte → courriel ; un membre du personnel → cloche, et courriel si NI le propriétaire
 * (case « Recevoir les avis par courriel » de sa fiche, `receives_emails`) NI lui-même (`notify_by_email`, page
 * « Avis ») ne l'ont coupé (revue Pat, étape 6, D3) ; un client → courriel et cloche.
 * Toute valeur saisie passe par Gabarit::texte() (Markdown échappé).
 */
abstract class AvisBase extends Notification
{
    /**
     * Le droit qui fait recevoir cet avis au personnel (posé par Avis::auGarage ; `null` = le propriétaire seul).
     * Gardé dans la cloche : un employé à qui l'on retire le droit ne voit plus ces avis (revue Pat, étape 6, D10).
     */
    public ?string $droit = null;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return match (true) {
            $notifiable instanceof AnonymousNotifiable => ['mail'],
            $notifiable instanceof User => $notifiable->recoitLesAvisParCourriel() ? ['mail', 'database'] : ['database'],
            default => $this->cloche() ? ['mail', 'database'] : ['mail'],
        };
    }

    /**
     * @return array{sujet: string, salutation: string, lignes: list<string>, bouton: ?array{0: string, 1: string}, titre: string, texte: string, lien: ?string, cles?: array<string, string>}
     */
    abstract protected function contenu(object $notifiable): array;

    /** Faux pour un avis qui n'a rien à faire dans la cloche (ex. avis envoyé à une adresse). */
    protected function cloche(): bool
    {
        return true;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->contenu($notifiable);
        $message = Gabarit::message($c['sujet'], $c['salutation']);

        foreach ($c['lignes'] as $ligne) {
            $message->line($ligne);
        }

        if ($c['bouton']) {
            $message->action($c['bouton'][0], $c['bouton'][1]);
        }

        return $message;
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $c = $this->contenu($notifiable);

        return ['titre' => $c['titre'], 'texte' => $c['texte'], 'lien' => $c['lien']] + ($c['cles'] ?? [])
            + ($notifiable instanceof User ? ['droit' => $this->droit ?? User::AVIS_DU_PROPRIETAIRE] : []);
    }
}
