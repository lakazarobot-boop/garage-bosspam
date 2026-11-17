<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Enums\StatutClient;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ClientRequest;
use App\Models\ActivityLog;
use App\Models\Client;
use App\Notifications\Client\AccesClient;
use App\Support\Journal;
use App\Support\MessageAcces;
use App\Support\Porte;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Comptes clients gérés par le garage (cahier M3). Toutes les routes exigent le droit « Clients ».
 */
class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $statut = StatutClient::tryFrom((string) $request->query('statut'));
        $recherche = trim((string) $request->query('q'));

        $clients = Client::query()
            ->recherche($recherche)
            ->when($statut, fn ($q) => $q->where('status', $statut->value))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(20)
            ->withQueryString();

        $compteurs = Client::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('garage.clients.index', compact('clients', 'statut', 'recherche', 'compteurs'));
    }

    public function create(): View
    {
        return view('garage.clients.create', ['client' => new Client(['contact_preference' => 'courriel'])]);
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        $auteur = $request->user('garage');

        $client = new Client($request->validated());
        $client->forceFill([
            'status' => StatutClient::Invite,
            'source' => 'garage',
            'created_by_user_id' => $auteur->id,
            'last_activity_at' => now(),
        ])->save();

        $client->attribuerCodeAcces();
        Journal::consigner($auteur, ActionJournal::ClientCree, $client);

        return redirect()->route('garage.clients.show', $client)
            ->with('statut', 'Fiche créée. Transmettez maintenant le code au client.');
    }

    public function show(Client $client): View
    {
        $code = $client->estInvite() ? $client->codeAcces() : null;

        $journal = ActivityLog::query()
            ->where('subject_type', $client->getMorphClass())
            ->where('subject_id', $client->id)
            ->with('auteur')
            ->latest('created_at')->latest('id')
            ->limit(15)
            ->get();

        return view('garage.clients.show', [
            'vehicules' => $client->vehicles()->with('photos')->get(),
            'rendezVous' => $client->appointments()->with(['service', 'vehicle'])->latest('starts_at')->limit(10)->get(),
            'demandes' => $client->demandes()->latest()->get(),
            'client' => $client,
            'code' => $code,
            'message' => $code ? MessageAcces::texte($client, $code) : null,
            'journal' => $journal,
        ]);
    }

    public function edit(Client $client): View
    {
        return view('garage.clients.edit', compact('client'));
    }

    public function update(ClientRequest $request, Client $client): RedirectResponse
    {
        $ancienCourriel = $client->email;
        $client->fill($request->validated());
        $champs = array_keys($client->getDirty());

        if ($champs === []) {
            return redirect()->route('garage.clients.show', $client)->with('statut', 'Aucun changement à enregistrer.');
        }

        $client->save();
        $client->noterActivite();

        if (in_array('email', $champs, true) && $client->aEteActive()) {
            $client->avertirAncienneAdresse($ancienCourriel);
        }

        Journal::consigner($request->user('garage'), ActionJournal::ClientModifie, $client, [
            'champs' => array_map(fn ($champ) => ClientRequest::LIBELLES[$champ] ?? $champ, $champs),
        ]);

        return redirect()->route('garage.clients.show', $client)->with('statut', in_array('email', $champs, true) && $client->aEteActive()
            ? 'Fiche enregistrée. L\'ancienne adresse du client a été prévenue du changement de courriel.'
            : 'Fiche enregistrée.');
    }

    /** Nouveau code : l'ancien cesse aussitôt de fonctionner (D16). */
    public function regenererCode(Request $request, Client $client): RedirectResponse
    {
        if (! $client->estInvite()) {
            return back()->with('erreur', 'Ce compte n\'attend pas d\'activation : il n\'a pas besoin de code.');
        }

        $client->attribuerCodeAcces();
        Journal::consigner($request->user('garage'), ActionJournal::ClientCodeRegenere, $client);

        return redirect()->route('garage.clients.show', $client)
            ->with('statut', 'Nouveau code créé. L\'ancien ne fonctionne plus : transmettez celui-ci au client.');
    }

    /** Courriel n° 2 : parti APRÈS la réponse, pour qu'une lenteur du serveur de courriel ne bloque pas la page. */
    public function envoyerAcces(Request $request, Client $client): RedirectResponse
    {
        if (! $client->estInvite()) {
            return back()->with('erreur', 'Ce compte n\'attend pas d\'activation.');
        }

        $code = $client->codeAcces() ?? $client->attribuerCodeAcces();
        Journal::consigner($request->user('garage'), ActionJournal::ClientAccesEnvoye, $client);

        defer(function () use ($client, $code) {
            try {
                $client->notify(new AccesClient($code));
            } catch (Throwable $erreur) {
                Log::error('Courriel d\'accès non parti', ['client' => $client->ref, 'erreur' => Porte::sansCourriel($erreur->getMessage())]);
            }
        });

        return redirect()->route('garage.clients.show', $client)
            ->with('statut', 'Courriel envoyé à '.$client->email.'.');
    }

    public function ficheAcces(Client $client): View|RedirectResponse
    {
        $code = $client->estInvite() ? $client->codeAcces() : null;

        if (! $code) {
            return redirect()->route('garage.clients.show', $client)
                ->with('erreur', 'Aucun code à imprimer pour ce client.');
        }

        return view('garage.clients.fiche-acces', compact('client', 'code'));
    }

    public function desactiver(Request $request, Client $client): RedirectResponse
    {
        if ($client->status === StatutClient::Desactive) {
            return back();
        }

        $client->forceFill(['status' => StatutClient::Desactive])->save();
        Journal::consigner($request->user('garage'), ActionJournal::ClientDesactive, $client);

        return redirect()->route('garage.clients.show', $client)
            ->with('statut', 'Compte désactivé : le client ne peut plus se connecter ni utiliser son code.');
    }

    /** Un compte jamais activé redevient « en attente d'activation » ; un compte déjà activé redevient actif. */
    public function reactiver(Request $request, Client $client): RedirectResponse
    {
        if ($client->status !== StatutClient::Desactive) {
            return back();
        }

        $client->forceFill(['status' => $client->activated_at ? StatutClient::Actif : StatutClient::Invite])->save();
        $client->noterActivite();
        Journal::consigner($request->user('garage'), ActionJournal::ClientReactive, $client);

        return redirect()->route('garage.clients.show', $client)->with('statut', $client->estInvite()
            ? 'Compte réactivé. Son code d\'origine fonctionne de nouveau : régénérez-le si vous aviez désactivé le compte parce que le code avait circulé.'
            : 'Compte réactivé.');
    }
}
