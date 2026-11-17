<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\Destruction;
use App\Support\DonneesClient;
use App\Support\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Loi 25, côté garage : PROPRIÉTAIRE seulement (modélisation § 5 : ni les employés). Exporter toutes les données
 * d'un client (réponse à une demande d'accès, notes internes comprises) ; le supprimer définitivement.
 */
class DonneesClientController extends Controller
{
    public function exporter(Request $request, Client $client): JsonResponse
    {
        Journal::consigner($request->user('garage'), ActionJournal::ClientDonneesExportees, $client);

        return response()->json(DonneesClient::pour($client, complet: true), 200, [
            'Content-Disposition' => 'attachment; filename="donnees-'.strtolower($client->ref).'.json"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Il faut retaper la référence du client : une suppression ne se défait pas. */
    public function detruire(Request $request, Client $client): RedirectResponse
    {
        $request->validateWithBag('destruction', ['confirmation' => ['required', 'string', 'in:'.$client->ref]], [
            'confirmation.required' => 'Retapez la référence du client pour confirmer.',
            'confirmation.in' => 'Ce n\'est pas la référence de ce client : rien n\'a été supprimé.',
        ]);

        $ref = $client->ref;
        $nombres = Destruction::client($client);
        Journal::consigner($request->user('garage'), ActionJournal::ClientDetruit, null, ['client' => $ref] + $nombres);

        return redirect()->route('garage.clients')->with('statut', 'Client '.$ref.' supprimé définitivement, avec '
            .$nombres['vehicules'].' véhicule(s), '.$nombres['rendez_vous'].' rendez-vous et '.$nombres['photos'].' photo(s).');
    }
}
