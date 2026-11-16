<?php

namespace App\Http\Controllers\Garage;

use App\Enums\StatutClient;
use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Accueil du tableau de bord (modélisation § 8). Étape 1 : la carte « Codes non utilisés ». */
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

        return view('garage.tableau-de-bord', compact('codes'));
    }
}
