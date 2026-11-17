<?php

namespace App\Notifications\Client;

use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;
use Illuminate\Support\Carbon;

/**
 * Loi 25 : avis par courriel AVANT un changement important de la politique de confidentialité (politique, section 9 ;
 * revue Pat, étape 6, D15). Envoyé par la commande `politique:annoncer-changement`, jamais seul : c'est le garage qui
 * juge le changement important. Le résumé est écrit par le garage ; il passe par Gabarit::texte (Markdown échappé).
 */
class AvisPolitique extends AvisBase
{
    public function __construct(public readonly string $resume) {}

    protected function contenu(object $notifiable): array
    {
        $date = Carbon::parse(config('garage.politique_date'));
        $quand = $date->isFuture() ? 'change le **'.Format::date($date).'**' : 'a changé le **'.Format::date($date).'**';
        $texte = 'Notre politique de confidentialité '.$quand.'. Ce qui change : '.G::texte($this->resume);
        $lien = route('confidentialite');

        return [
            'sujet' => 'Notre politique de confidentialité change',
            'salutation' => 'Bonjour '.G::texte($notifiable->first_name ?? '').',',
            'lignes' => [$texte, 'Une question, ou vous ne voulez plus que nous gardions vos renseignements ? Écrivez à notre responsable : '.G::texte(reglage('confidentialite.responsable_courriel') ?: reglage('garage.courriel')).'.'],
            'bouton' => ['Lire la nouvelle politique', $lien],
            'titre' => 'Politique de confidentialité modifiée', 'texte' => str_replace(['**', '\\'], '', $texte), 'lien' => $lien,
        ];
    }
}
