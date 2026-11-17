<?php

namespace App\Http\Controllers\Client;

use App\Exceptions\CreneauPris;
use App\Exceptions\RendezVousNonModifiable;
use App\Exceptions\TransitionInterdite;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Support\Format;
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
                // Le complément exact de « à venir » (revue Pat, étape 4, P7 : une autre date proposée à venir n'est pas passée).
                ->where(fn ($q) => $q->whereNotIn('status', ['en_attente', 'confirme', 'proposition'])
                    ->orWhere(fn ($passe) => $passe->where('starts_at', '<', now())
                        ->whereDoesntHave('propositions', fn ($p) => $p->where('status', 'en_attente')->where('starts_at', '>=', now()))))
                ->with(['service', 'vehicle'])->latest('starts_at')->paginate(15),
        ]);
    }

    public function show(Request $request, string $rdv): View
    {
        $rdv = $this->sien($request, $rdv);
        $rdv->load(['service', 'vehicle', 'photos', 'propositionEnAttente']);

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

    /** Réponse à l'autre date proposée par le garage (D14). */
    public function accepterProposition(Request $request, string $rdv): RedirectResponse
    {
        $rdv = $this->sien($request, $rdv);

        try {
            $rdv = TransitionRendezVous::accepterProposition($rdv, $this->propositionVue($request));
        } catch (TransitionInterdite|CreneauPris $erreur) {
            return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('statut', 'C\'est noté : votre rendez-vous est déplacé au '.Format::date($rdv->starts_at).', '.Format::heureRonde($rdv->starts_at).', et confirmé.');
    }

    public function refuserProposition(Request $request, string $rdv): RedirectResponse
    {
        $rdv = $this->sien($request, $rdv);

        try {
            TransitionRendezVous::refuserProposition($rdv, $this->propositionVue($request));
        } catch (TransitionInterdite|CreneauPris $erreur) {
            return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('erreur', $erreur->getMessage());
        }

        return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('statut', 'C\'est noté : vous gardez votre date d\'origine, en attente. Le garage va vous recontacter.');
    }

    /** La proposition que le client a eue sous les yeux (revue Pat, étape 4, P4). */
    private function propositionVue(Request $request): int
    {
        return (int) $request->validate(['proposition' => ['required', 'integer', 'min:1']])['proposition'];
    }

    private function sien(Request $request, string $ref): Appointment
    {
        return $request->user('client')->appointments()->where('ref', $ref)->firstOrFail();
    }
}
