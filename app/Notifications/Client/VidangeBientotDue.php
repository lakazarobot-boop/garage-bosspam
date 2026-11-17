<?php

namespace App\Notifications\Client;

use App\Models\Vehicle;
use App\Notifications\AvisBase;
use App\Notifications\Gabarit as G;
use App\Support\Format;
use Illuminate\Support\Facades\URL;

/**
 * N° 14 : rappel de vidange, SEULEMENT si le client l'a demandé (LCAP : consentement explicite, daté), avec un lien
 * pour l'arrêter sans connexion (lien signé) et l'identification de l'expéditeur, adresse postale comprise.
 */
class VidangeBientotDue extends AvisBase
{
    public function __construct(public readonly Vehicle $vehicule) {}

    protected function contenu(object $notifiable): array
    {
        $v = $this->vehicule;
        $prochaine = $v->prochaineVidange();
        $quand = implode(' ', array_filter([
            $prochaine['km'] !== null ? 'vers '.number_format($prochaine['km'], 0, ',', ' ').' km' : null,
            $prochaine['date'] ? 'ou vers le '.Format::date($prochaine['date']) : null,
        ]));
        $texte = 'La vidange de votre '.G::texte($v->nom()).' est bientôt due'.($quand ? ' ('.$quand.')' : '').'.';
        $arreter = URL::signedRoute('rappels-vidange.arreter', ['vehicule' => $v->ref]);

        return [
            'sujet' => 'Vidange bientôt due', 'salutation' => 'Bonjour '.G::texte($v->client?->first_name).',',
            'lignes' => [$texte, 'Prenez rendez-vous dans votre espace client, ou appelez le '.G::texte(reglage('garage.telephone')).'.',
                'Vous recevez ce rappel parce que vous l\'avez demandé. [Ne plus recevoir ces rappels pour ce véhicule]('.$arreter.').',
                // LCAP (revue Pat, étape 6, D11) : nom, adresse postale et moyen de joindre l'expéditeur.
                G::texte(reglage('garage.nom_legal') ?: reglage('garage.nom')).' · '.G::texte(reglage('garage.adresse_postale')).' · '.G::texte(reglage('garage.telephone')).' · '.G::texte(reglage('garage.courriel'))],
            'bouton' => ['Prendre rendez-vous', route('client.reservation.nouvelle')],
            'titre' => 'Vidange bientôt due', 'texte' => str_replace('\\', '', $texte), 'lien' => route('client.vehicules.show', $v->ref),
            'cles' => ['vehicule' => $v->ref, 'client_ref' => $v->client?->ref],
        ];
    }
}
