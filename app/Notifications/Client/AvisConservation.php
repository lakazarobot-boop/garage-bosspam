<?php

namespace App\Notifications\Client;

use App\Enums\StatutClient;
use App\Models\Client;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;

/**
 * § 7.1 : 35 mois sans activité → le compte sera détruit dans 30 jours. Le moyen de le garder dépend du client
 * (revue Pat, étape 6, D8) : un compte actif se garde par une connexion ; un client invité (jamais activé) ou
 * désactivé ne peut pas se connecter : il répond au courriel (adresse de réponse = le garage) ou appelle.
 */
class AvisConservation extends AvisBase
{
    public function __construct(public readonly Client $client) {}

    protected function cloche(): bool
    {
        return false;
    }

    protected function contenu(object $notifiable): array
    {
        $date = Format::date(now()->addDays(30));
        $connexion = $this->client->status === StatutClient::Actif;
        $quoi = $connexion ? 'Votre espace client' : 'Votre dossier de client';
        $texte = $quoi.' n\'a pas été utilisé depuis près de trois ans. Comme le prévoit notre politique de confidentialité, il sera supprimé le **'.$date.'**, avec vos véhicules, vos rendez-vous et vos photos.';
        $garder = $connexion
            ? 'Pour le garder, il suffit de vous connecter avant cette date.'
            : 'Pour le garder, répondez à ce courriel ou appelez-nous au '.G::texte(reglage('garage.telephone')).' avant cette date.';

        return [
            'sujet' => ($connexion ? 'Votre espace client' : 'Votre dossier').' sera supprimé dans 30 jours',
            'salutation' => 'Bonjour '.G::texte($this->client->first_name).',',
            'lignes' => [$texte, $garder.' Pour qu\'il soit supprimé, vous n\'avez rien à faire.'],
            'bouton' => $connexion ? ['Me connecter', route('client.connexion')] : null,
            'titre' => 'Suppression dans 30 jours', 'texte' => strip_tags(str_replace('**', '', $texte)), 'lien' => $connexion ? route('client.connexion') : null,
        ];
    }
}
