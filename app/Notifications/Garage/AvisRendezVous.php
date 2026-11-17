<?php

namespace App\Notifications\Garage;

use App\Models\Appointment;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;

/** Avis au personnel (droit « Demandes et rendez-vous ») sur un rendez-vous (modélisation § 7, n° 4, 5, 9 à 11). */
class AvisRendezVous extends AvisBase
{
    public function __construct(public readonly string $cas, public readonly Appointment $rdv) {}

    protected function contenu(object $notifiable): array
    {
        $rdv = $this->rdv;
        $client = G::texte($rdv->client?->nomComplet() ?? 'Client supprimé');
        $quand = Format::date($rdv->starts_at).', '.Format::heureRonde($rdv->starts_at);
        $service = G::texte($rdv->service->name);
        $proposition = $rdv->propositionEnAttente;

        [$sujet, $texte] = match ($this->cas) {
            'a_valider' => ['Rendez-vous à confirmer', "{$client} demande un rendez-vous : {$service}, le {$quand}."],
            'nouveau_confirme' => ['Nouveau rendez-vous', "{$client} a réservé : {$service}, le {$quand} (confirmé automatiquement)."],
            'proposition_acceptee' => ['Autre date acceptée', "{$client} a accepté l'autre date : {$service}, le {$quand}."],
            'proposition_refusee' => ['Autre date refusée', "{$client} garde sa date du {$quand} ({$service}) : le rendez-vous est en attente, à reprendre avec lui."],
            'proposition_expiree' => ['Autre date restée sans réponse', "{$client} n'a pas répondu à temps ; le rendez-vous du {$quand} ({$service}) est en attente."],
            'modifie_par_client' => ['Rendez-vous modifié par le client', "{$client} a modifié son rendez-vous : {$service}, le {$quand}. À confirmer."],
            'annule_par_client' => ['Rendez-vous annulé par le client', "{$client} a annulé son rendez-vous du {$quand} ({$service}). Le créneau est libre."],
        };

        $lien = route('garage.rendez-vous.show', $rdv);

        return [
            'sujet' => $sujet,
            'salutation' => 'Bonjour,',
            'lignes' => [$texte],
            'bouton' => ['Ouvrir le rendez-vous', $lien],
            'titre' => $sujet,
            'texte' => str_replace('\\', '', $texte),
            'lien' => $lien,
            'cles' => ['rdv' => $rdv->ref, 'client_ref' => $rdv->client?->ref],
        ];
    }
}
