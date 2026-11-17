<?php

namespace App\Http\Controllers;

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

    /** LCAP : arrêter d'un clic les rappels de vidange d'un véhicule (lien signé du courriel, sans connexion). */
    public function arreterRappelsVidange(Vehicle $vehicule): View
    {
        if ($vehicule->oil_reminders_enabled) {
            $vehicule->forceFill(['oil_reminders_enabled' => false])->save(); // le consentement daté est retiré aussi
        }

        return view('public.rappels-arretes', ['vehicule' => $vehicule]);
    }

    private function liste(object $personne, string $vue): View
    {
        $avis = $personne->notifications()->latest()->limit(50)->get();
        $nonLus = $avis->whereNull('read_at')->pluck('id')->all();
        $personne->unreadNotifications()->update(['read_at' => now()]);

        return view($vue, compact('avis', 'nonLus', 'personne'));
    }
}
