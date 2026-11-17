<?php

namespace App\Http\Controllers\Client;

use App\Exceptions\RendezVousNonModifiable;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Support\TransitionRendezVous;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Mes rendez-vous (cahier M5) : à venir et passés, détail, annulation jusqu'à 48 h avant (D8). */
class RendezVousController extends Controller
{
    public function index(Request $request): View
    {
        $client = $request->user('client');
        $aVenir = $client->appointments()->aVenir()->with(['service', 'vehicle'])->get();

        return view('client.rendez-vous.index', [
            'aVenir' => $aVenir,
            'plafondAtteint' => $aVenir->count() >= (int) reglage('rdv.plafond_a_venir'),
            'passes' => $client->appointments()
                ->where(fn ($q) => $q->where('starts_at', '<', now())->orWhereNotIn('status', ['en_attente', 'confirme', 'proposition']))
                ->with(['service', 'vehicle'])->latest('starts_at')->paginate(15),
        ]);
    }

    public function show(Request $request, string $rdv): View
    {
        $rdv = $this->sien($request, $rdv);
        $rdv->load(['service', 'vehicle', 'photos']);

        return view('client.rendez-vous.show', ['rdv' => $rdv]);
    }

    public function annuler(Request $request, string $rdv): RedirectResponse
    {
        $rdv = $this->sien($request, $rdv);

        try {
            TransitionRendezVous::annulerParClient($rdv);
        } catch (RendezVousNonModifiable $erreur) {
            return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('statut', 'Rendez-vous annulé.');
    }

    private function sien(Request $request, string $ref): Appointment
    {
        return $request->user('client')->appointments()->where('ref', $ref)->firstOrFail();
    }
}
