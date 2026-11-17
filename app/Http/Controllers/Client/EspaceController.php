<?php

namespace App\Http\Controllers\Client;

use App\Enums\StatutRendezVous;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Tableau de bord du client (cahier M5) : prochain rendez-vous, demandes en attente, véhicules et leur entretien. */
class EspaceController extends Controller
{
    public function __invoke(Request $request): View
    {
        $client = $request->user('client');
        $aVenir = $client->appointments()->aVenir()->with(['service', 'vehicle'])->get();

        return view('client.espace', [
            'client' => $client,
            'prochain' => $aVenir->first(),
            'enAttente' => $aVenir->where('status', StatutRendezVous::EnAttente)->values(),
            'propositions' => $aVenir->where('status', StatutRendezVous::Proposition)->values(),
            'vehicules' => $client->vehicles()->get(),
            'plafondAtteint' => $aVenir->count() >= (int) reglage('rdv.plafond_a_venir'),
        ]);
    }
}
