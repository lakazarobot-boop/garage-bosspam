<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * La cloche (cahier M12) : les 50 derniers avis de la personne connectée, garage ou client. Les avis non lus sont
 * signalés, puis marqués lus à l'ouverture de la page. Le personnel y coupe ou rétablit ses courriels (§ 7).
 * Le lien « arrêter les rappels de vidange » d'un courriel (signé, sans connexion) est ici aussi.
 */
class AvisController extends Controller
{
    public function garage(Request $request): View
    {
        return $this->liste($request->user('garage'), 'garage.avis');
    }

    public function client(Request $request): View
    {
        return $this->liste($request->user('client'), 'client.avis');
    }

    /** Le personnel choisit de recevoir aussi les avis par courriel, ou la cloche seulement. */
    public function courriel(Request $request): RedirectResponse
    {
        $actif = $request->boolean('notify_by_email');
        $request->user('garage')->forceFill(['notify_by_email' => $actif])->save();

        return back()->with('statut', $actif ? 'Vous recevrez aussi ces avis par courriel.' : 'Vous ne recevrez plus ces avis par courriel : la cloche seulement.');
    }

    /**
     * LCAP : le lien signé d'un rappel de vidange, ouvert connecté ou non. La page demande de confirmer d'un bouton :
     * un antivirus de messagerie qui pré-ouvre les liens ne coupe rien (revue Pat, étape 6, D1).
     */
    public function confirmerArretRappelsVidange(Request $request, Vehicle $vehicule): View
    {
        return view('public.rappels-arretes', ['vehicule' => $vehicule, 'arretes' => ! $vehicule->oil_reminders_enabled, 'action' => $request->fullUrl()]);
    }

    /** Arrêt des rappels : la date du consentement est GARDÉE (preuve), la date de retrait s'y ajoute (Vehicle::booted). */
    public function arreterRappelsVidange(Vehicle $vehicule): View
    {
        if ($vehicule->oil_reminders_enabled) {
            $vehicule->forceFill(['oil_reminders_enabled' => false])->save();
        }

        return view('public.rappels-arretes', ['vehicule' => $vehicule, 'arretes' => true, 'action' => null]);
    }

    private function liste(object $personne, string $vue): View
    {
        // Le personnel ne voit que ce que ses droits ACTUELS lui laissent voir (revue Pat, étape 6, D10).
        $visibles = fn () => $personne instanceof User ? $personne->avisVisibles() : $personne->notifications();
        $avis = $visibles()->latest()->limit(50)->get();
        $nonLus = $avis->whereNull('read_at')->pluck('id')->all();
        $visibles()->whereNull('read_at')->update(['read_at' => now()]);

        return view($vue, compact('avis', 'nonLus', 'personne'));
    }
}
