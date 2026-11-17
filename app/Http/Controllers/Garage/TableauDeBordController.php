<?php

namespace App\Http\Controllers\Garage;

use App\Enums\StatutClient;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Accueil du tableau de bord (modélisation § 8). Étape 1 : la carte « Codes non utilisés ».
 * Étape 2 : la carte « Avant d'ouvrir les réservations » (heures provisoires, services sans prix affiché).
 */
class TableauDeBordController extends Controller
{
    public function __invoke(Request $request): View
    {
        $codes = null;

        if ($request->user('garage')->can('clients')) {
            $enAttente = Client::query()->where('status', StatutClient::Invite->value);

            $codes = [
                'total' => (clone $enAttente)->count(),
                'a_relancer' => (clone $enAttente)->where('access_code_generated_at', '<', now()->subDays(Client::JOURS_AVANT_RELANCE))->count(),
                'plus_anciens' => (clone $enAttente)->orderBy('access_code_generated_at')->limit(5)->get(),
            ];
        }

        $aRegler = [];
        $utilisateur = $request->user('garage');

        if ($utilisateur->can('parametres') && reglage('heures.confirmees_le') === null) {
            $aRegler[] = ['icone' => 'clock', 'texte' => 'Vos heures d\'ouverture sont provisoires : vérifiez-les et confirmez-les.', 'route' => 'garage.parametres.heures', 'lien' => 'Heures d\'ouverture'];
        }

        if ($utilisateur->can('services')) {
            $sansPrix = Service::query()->where('is_active', true)->where('show_price', false)->count();

            if ($sansPrix > 0) {
                $aRegler[] = ['icone' => 'wrench', 'texte' => $sansPrix.' '.($sansPrix > 1 ? 'services actifs n\'affichent' : 'service actif n\'affiche').' aucun prix ; les durées de départ sont provisoires.', 'route' => 'garage.services', 'lien' => 'Services'];
            }
        }

        return view('garage.tableau-de-bord', compact('codes', 'aRegler'));
    }
}
