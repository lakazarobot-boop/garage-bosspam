<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Enums\StatutClient;
use App\Enums\StatutDemande;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Public\DemandeController as FormulaireDemande;
use App\Models\Client;
use App\Models\ServiceRequest;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Boîte « Demandes » (cahier M2, modélisation § 6.2) — droit « Demandes et rendez-vous ».
 * Convertir crée une fiche client et son code : il faut AUSSI le droit « Clients ».
 */
class DemandeController extends Controller
{
    public function index(Request $request): View
    {
        $statut = StatutDemande::tryFrom((string) $request->query('statut', StatutDemande::Nouvelle->value));

        return view('garage.demandes.index', [
            'demandes' => ServiceRequest::query()->with('service')
                ->when($statut, fn ($q) => $q->where('status', $statut->value))
                ->latest()->paginate(20)->withQueryString(),
            'statut' => $statut,
            'compteurs' => ServiceRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(ServiceRequest $demande): View
    {
        $demande->load(['service', 'photos', 'client', 'traitePar']);

        return view('garage.demandes.show', [
            'demande' => $demande,
            'clientExistant' => $demande->status === StatutDemande::Nouvelle
                ? Client::withTrashed()->where('email', $demande->email)->first()
                : null,
            'periodes' => FormulaireDemande::PERIODES,
        ]);
    }

    /** Fiche, véhicule et adresse préremplis, code généré (§ 6.2) ; ou rattachée au client qui a déjà ce courriel. */
    public function convertir(Request $request, ServiceRequest $demande): RedirectResponse
    {
        abort_unless($request->user('garage')->can('clients'), 403);

        if ($demande->status !== StatutDemande::Nouvelle) {
            return back()->with('erreur', 'Cette demande a déjà été traitée.');
        }

        $auteur = $request->user('garage');

        if (Client::onlyTrashed()->where('email', $demande->email)->exists()) {
            return back()->with('erreur', 'Une ancienne fiche supprimée porte ce courriel : demandez au propriétaire de la récupérer avant de convertir la demande.');
        }

        $ajouterVehicule = $request->boolean('ajouter_vehicule');

        $client = DB::transaction(function () use ($demande, $auteur, $ajouterVehicule) {
            $client = Client::withTrashed()->where('email', $demande->email)->first();
            $nouveau = $client === null;

            if ($nouveau) {
                $client = new Client;
                $client->forceFill([
                    'first_name' => $demande->first_name, 'last_name' => $demande->last_name, 'email' => $demande->email,
                    'phone' => $demande->phone, 'city' => $demande->city, 'postal_code' => $demande->postal_code,
                    'contact_preference' => 'courriel', 'status' => StatutClient::Invite, 'source' => 'demande',
                    'created_by_user_id' => $auteur->id, 'last_activity_at' => now(),
                ])->save();
                $client->attribuerCodeAcces();
                Journal::consigner($auteur, ActionJournal::ClientCree, $client, ['demande' => $demande->ref]);
            }

            // Fiche existante : le véhicule tapé par un visiteur n'y entre que si le garage le coche (revue Pat, D1).
            if ($demande->vehicle_make && $demande->vehicle_model && ($nouveau || $ajouterVehicule)) {
                $client->vehicles()->firstOrCreate(
                    ['make' => $demande->vehicle_make, 'model' => $demande->vehicle_model, 'year' => $demande->vehicle_year],
                );
            }

            $demande->forceFill([
                'status' => StatutDemande::Convertie, 'client_id' => $client->id,
                'handled_by_user_id' => $auteur->id, 'handled_at' => now(), 'last_exchange_at' => now(),
            ])->save();
            Journal::consigner($auteur, ActionJournal::DemandeConvertie, $demande, ['client' => $client->ref]);

            return $client;
        });

        return redirect()->route('garage.clients.show', $client)->with('statut', $client->wasRecentlyCreated
            ? 'Fiche créée à partir de la demande '.$demande->ref.'. Transmettez maintenant le code au client.'
            : 'Demande '.$demande->ref.' rattachée à ce client, qui avait déjà une fiche.');
    }

    public function refuser(Request $request, ServiceRequest $demande): RedirectResponse
    {
        if ($demande->status !== StatutDemande::Nouvelle) {
            return back()->with('erreur', 'Cette demande a déjà été traitée.');
        }

        $motif = $request->validate(['motif' => ['required', 'string', 'max:500']], ['motif.required' => 'Indiquez le motif : il sera envoyé au visiteur.'])['motif'];

        $demande->forceFill([
            'status' => StatutDemande::Refusee, 'refusal_reason' => trim($motif),
            'handled_by_user_id' => $request->user('garage')->id, 'handled_at' => now(), 'last_exchange_at' => now(),
        ])->save();
        Journal::consigner($request->user('garage'), ActionJournal::DemandeRefusee, $demande);

        return redirect()->route('garage.demandes')->with('statut', 'Demande '.$demande->ref.' refusée.');
    }

    public function archiver(Request $request, ServiceRequest $demande): RedirectResponse
    {
        if ($demande->status !== StatutDemande::Nouvelle) {
            return back()->with('erreur', 'Cette demande a déjà été traitée.');
        }

        $demande->forceFill(['status' => StatutDemande::Archivee, 'handled_by_user_id' => $request->user('garage')->id, 'handled_at' => now()])->save();
        Journal::consigner($request->user('garage'), ActionJournal::DemandeArchivee, $demande);

        return redirect()->route('garage.demandes')->with('statut', 'Demande '.$demande->ref.' archivée.');
    }
}
