<?php

namespace App\Http\Controllers\Client;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Notifications\Garage\SuppressionDemandee;
use App\Support\Avis;
use App\Support\DonneesClient;
use App\Support\Format;
use App\Support\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Loi 25, côté client : « Mes données » (version lisible et fichier JSON, portabilité) et la demande de suppression
 * du compte — le garage est avisé ; sans geste de sa part, la suppression se fait d'elle-même à 30 jours (§ 7.1).
 */
class DonneesController extends Controller
{
    public function voir(Request $request): View
    {
        return view('client.donnees', ['donnees' => DonneesClient::pour($request->user('client'))]);
    }

    public function telecharger(Request $request): JsonResponse
    {
        $client = $request->user('client');

        return response()->json(DonneesClient::pour($client), 200, [
            'Content-Disposition' => 'attachment; filename="mes-donnees-'.strtolower($client->ref).'.json"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function demanderSuppression(Request $request): RedirectResponse
    {
        $request->validateWithBag('suppression', [
            'mot_de_passe_suppression' => ['bail', 'required', 'string', 'current_password:client'],
        ], ['mot_de_passe_suppression.current_password' => 'Ce mot de passe n\'est pas le bon.'], ['mot_de_passe_suppression' => 'mot de passe']);

        $client = $request->user('client');

        if ($client->deletion_requested_at === null) {
            $client->forceFill(['deletion_requested_at' => now()])->save();
            Journal::consigner(null, ActionJournal::ClientSuppressionDemandee, $client);
            Avis::auGarage(null, new SuppressionDemandee($client)); // au propriétaire, responsable des renseignements
        }

        return redirect()->route('client.profil')->with('statut', 'Demande reçue : votre compte et vos données seront supprimés au plus tard le '
            .Format::date($client->deletion_requested_at->copy()->addDays(30)).'. Vous pouvez annuler la demande d\'ici là.');
    }

    public function annulerSuppression(Request $request): RedirectResponse
    {
        $client = $request->user('client');

        if ($client->deletion_requested_at !== null) {
            $client->forceFill(['deletion_requested_at' => null])->save();
            Journal::consigner(null, ActionJournal::ClientSuppressionAnnulee, $client);
        }

        return redirect()->route('client.profil')->with('statut', 'Demande annulée : votre compte est gardé.');
    }
}
