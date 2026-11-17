<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\VehiculeRequest;
use App\Models\Vehicle;
use App\Support\PiecesJointes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Mes véhicules (cahier M5). Un client n'atteint QUE ses véhicules : chaque référence est cherchée parmi les
 * siens, une autre donne 404 (critère 9).
 */
class VehiculeController extends Controller
{
    /** Photos par véhicule, au plus. */
    public const PHOTOS_MAX = 12;

    public function index(Request $request): View
    {
        return view('client.vehicules.index', ['vehicules' => $request->user('client')->vehicles()->get()]);
    }

    public function create(): View
    {
        return view('client.vehicules.create', ['vehicule' => new Vehicle(['oil_interval_km' => 8000, 'oil_interval_months' => 6])]);
    }

    public function store(VehiculeRequest $request): RedirectResponse
    {
        $vehicule = $request->user('client')->vehicles()->create($request->donnees());
        $request->user('client')->noterActivite();

        return redirect()->route('client.vehicules.show', $vehicule->ref)->with('statut', 'Véhicule ajouté. Vous pouvez y joindre des photos.');
    }

    public function show(Request $request, string $vehicule): View
    {
        $vehicule = $this->sien($request, $vehicule);
        $vehicule->load('photos');

        return view('client.vehicules.show', [
            'vehicule' => $vehicule,
            'rendezVous' => $vehicule->appointments()->with('service')->latest('starts_at')->limit(5)->get(),
        ]);
    }

    public function edit(Request $request, string $vehicule): View
    {
        return view('client.vehicules.edit', ['vehicule' => $this->sien($request, $vehicule)]);
    }

    public function update(VehiculeRequest $request, string $vehicule): RedirectResponse
    {
        $vehicule = $this->sien($request, $vehicule);
        $vehicule->fill($request->donnees())->save();
        $request->user('client')->noterActivite();

        return redirect()->route('client.vehicules.show', $vehicule->ref)->with('statut', 'Véhicule enregistré.');
    }

    /** Mis à la corbeille 30 jours (cahier § 7.1) ; les rendez-vous passés le gardent. */
    public function destroy(Request $request, string $vehicule): RedirectResponse
    {
        $vehicule = $this->sien($request, $vehicule);
        $vehicule->delete();

        return redirect()->route('client.vehicules')->with('statut', 'Véhicule retiré de votre espace. Une erreur ? Le garage peut le récupérer pendant 30 jours.');
    }

    public function ajouterPhotos(Request $request, string $vehicule): RedirectResponse
    {
        $vehicule = $this->sien($request, $vehicule);
        $place = self::PHOTOS_MAX - $vehicule->photos()->count();

        $request->validateWithBag('photos', [
            'photos' => ['required', 'array', 'min:1', 'max:'.max($place, 0)],
            'photos.*' => PiecesJointes::regles(),
        ], [
            'photos.required' => 'Choisissez au moins une photo.',
            'photos.max' => $place > 0 ? 'Vous pouvez encore ajouter '.$place.' photo'.($place > 1 ? 's' : '').'.' : 'Ce véhicule a déjà '.self::PHOTOS_MAX.' photos : retirez-en une d\'abord.',
            'photos.*.mimes' => 'Photos JPEG, PNG, WebP ou iPhone (HEIC) seulement.',
            'photos.*.max' => 'Une photo dépasse 10 Mo.',
        ]);

        foreach ($request->file('photos') as $fichier) {
            PiecesJointes::enregistrer($fichier, $vehicule);
        }

        return redirect()->route('client.vehicules.show', $vehicule->ref)->with('statut', count($request->file('photos')) > 1 ? 'Photos ajoutées.' : 'Photo ajoutée.');
    }

    public function supprimerPhoto(Request $request, string $vehicule, string $photo): RedirectResponse
    {
        $vehicule = $this->sien($request, $vehicule);
        $vehicule->photos()->where('ref', $photo)->firstOrFail()->delete();

        return redirect()->route('client.vehicules.show', $vehicule->ref)->with('statut', 'Photo retirée.');
    }

    private function sien(Request $request, string $ref): Vehicle
    {
        return $request->user('client')->vehicles()->where('ref', $ref)->firstOrFail();
    }
}
