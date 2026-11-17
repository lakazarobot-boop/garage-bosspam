<?php

namespace App\Http\Controllers\Garage;

use App\Enums\StatutClient;
use App\Enums\StatutDemande;
use App\Enums\StatutRendezVous;
use App\Exceptions\AucunChangement;
use App\Exceptions\CreneauPris;
use App\Exceptions\HorsRegles;
use App\Exceptions\RendezVousChange;
use App\Exceptions\TransitionInterdite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\RendezVousRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\CalculCreneaux;
use App\Support\DateSaisie;
use App\Support\Format;
use App\Support\TransitionRendezVous;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Rendez-vous côté garage (cahier M7, étape 4) — droit « Demandes et rendez-vous » : boîte « À traiter », liste,
 * fiche, prise de rendez-vous pour un client, accepter, refuser, modifier en appliquant ou en proposant (D14),
 * annuler, terminer, absent. Toute écriture passe par TransitionRendezVous.
 */
class RendezVousController extends Controller
{
    public const PERIODES = ['a-venir' => 'À venir', 'passes' => 'Passés', 'tous' => 'Tous'];

    public function aTraiter(): View
    {
        return view('garage.rendez-vous.a-traiter', [
            'enAttente' => Appointment::query()->where('status', StatutRendezVous::EnAttente->value)
                ->with(['client', 'service', 'vehicle', 'dernierEvenement', 'propositionEnAttente'])->orderBy('starts_at')->get(),
            'propositions' => Appointment::query()->where('status', StatutRendezVous::Proposition->value)
                ->with(['client', 'service', 'vehicle', 'propositionEnAttente'])->orderBy('starts_at')->get(),
            'demandes' => ServiceRequest::query()->where('status', StatutDemande::Nouvelle->value)->with('service')->latest()->limit(5)->get(),
            'nombreDemandes' => ServiceRequest::query()->where('status', StatutDemande::Nouvelle->value)->count(),
        ]);
    }

    public function index(Request $request): View
    {
        $periode = $this->texte($request, 'periode');
        $periode = array_key_exists($periode, self::PERIODES) ? $periode : 'a-venir';
        $statut = StatutRendezVous::tryFrom($this->texte($request, 'statut'));
        $recherche = trim($this->texte($request, 'q'));

        $rendezVous = Appointment::query()->with(['client', 'service', 'vehicle'])
            ->when($periode === 'a-venir', fn ($q) => $q->where('starts_at', '>=', today())->orderBy('starts_at'))
            ->when($periode === 'passes', fn ($q) => $q->where('starts_at', '<', today())->orderByDesc('starts_at'))
            ->when($periode === 'tous', fn ($q) => $q->orderByDesc('starts_at'))
            ->when($statut, fn ($q) => $q->where('status', $statut->value))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($ou) => $ou
                ->where('ref', 'like', '%'.addcslashes($recherche, '%_\\').'%')
                ->orWhereHas('client', fn ($c) => $c->recherche($recherche))))
            ->paginate(25)->withQueryString();

        return view('garage.rendez-vous.index', compact('rendezVous', 'periode', 'statut', 'recherche'));
    }

    /** Sans client choisi : chercher le client. Avec `?client=CL-…` : le formulaire. */
    public function create(Request $request): View
    {
        $client = $this->texte($request, 'client') !== '' ? $this->clientReservable($this->texte($request, 'client')) : null;
        // Venant du calendrier (étape 5) : la date et l'heure du créneau touché suivent jusqu'au formulaire.
        // Une date qui n'existe pas (31 février, mois 13) est ignorée, jamais une page 500 (revue Pat, D3).
        $prerempli = array_filter([
            'date' => DateSaisie::jour($this->texte($request, 'date'))?->toDateString(),
            'heure' => DateSaisie::heure($this->texte($request, 'heure')),
        ]);

        if ($client === null) {
            $recherche = trim($this->texte($request, 'q'));

            return view('garage.rendez-vous.choisir-client', [
                'prerempli' => $prerempli,
                'recherche' => $recherche,
                'clients' => Client::query()->where('status', '!=', StatutClient::Desactive->value)
                    ->when($recherche !== '', fn ($q) => $q->recherche($recherche))
                    ->orderBy('last_name')->orderBy('first_name')->paginate(15)->withQueryString(),
            ]);
        }

        return view('garage.rendez-vous.formulaire', $this->donneesFormulaire($client, null) + ['prerempli' => $prerempli]);
    }

    public function store(RendezVousRequest $request): RedirectResponse
    {
        $client = $request->client() ?? abort(404);
        abort_if($client->status === StatutClient::Desactive, 404);

        try {
            $rdv = TransitionRendezVous::reserverParGarage(
                $request->user('garage'), $client, $request->service(), $request->vehicule($client), $request->adresse(),
                $request->debut(), (int) $request->validated('duree'), $request->fraisCents(),
                $request->validated('notes_client'), $request->validated('notes_internes'), $request->boolean('forcer'),
            );
        } catch (HorsRegles|CreneauPris|TransitionInterdite $erreur) {
            return $this->horaireRefuse($erreur);
        }

        return redirect()->route('garage.rendez-vous.show', $rdv)
            ->with('statut', 'Rendez-vous pris pour '.$client->nomComplet().' : '.Format::date($rdv->starts_at).', '.Format::heureRonde($rdv->starts_at).'. Il est confirmé.');
    }

    public function show(Appointment $rdv): View
    {
        $rdv->load(['client', 'vehicle', 'service', 'photos', 'propositionEnAttente', 'evenements.personnel']);

        return view('garage.rendez-vous.show', [
            'rdv' => $rdv,
            'derniersDuClient' => $rdv->client ? $rdv->client->appointments()->whereKeyNot($rdv->id)->with('service')->latest('starts_at')->limit(5)->get() : collect(),
            'derniersDuVehicule' => $rdv->vehicle ? $rdv->vehicle->appointments()->whereKeyNot($rdv->id)->with('service')->latest('starts_at')->limit(5)->get() : collect(),
        ]);
    }

    public function edit(Appointment $rdv): View|RedirectResponse
    {
        if (! $rdv->status->retientUnCreneau()) {
            return redirect()->route('garage.rendez-vous.show', $rdv)->with('erreur', 'Ce rendez-vous est « '.mb_strtolower($rdv->status->libelle()).' » : il ne se modifie plus.');
        }

        return view('garage.rendez-vous.formulaire', $this->donneesFormulaire($rdv->client, $rdv));
    }

    public function update(RendezVousRequest $request, Appointment $rdv): RedirectResponse
    {
        try {
            $rdv = TransitionRendezVous::modifierParGarage($rdv, $request->user('garage'), [
                'service' => $request->service(),
                'vehicule' => $request->vehicule($rdv->client),
                'adresse' => $request->adresse(),
                'debut' => $request->debut(),
                'duree' => (int) $request->validated('duree'),
                'frais' => $request->fraisCents(),
                'notes_internes' => $request->validated('notes_internes'),
                'message' => $request->validated('message'),
            ], (string) $request->validated('mode'), $request->boolean('forcer'), (string) $request->validated('version'));
        } catch (RendezVousChange $erreur) {
            return redirect()->route('garage.rendez-vous.show', $rdv)->with('erreur', $erreur->getMessage());
        } catch (AucunChangement $erreur) {
            return redirect()->route('garage.rendez-vous.show', $rdv)->with('statut', $erreur->getMessage());
        } catch (HorsRegles|CreneauPris|TransitionInterdite $erreur) {
            return $this->horaireRefuse($erreur);
        }

        $rdv->load('propositionEnAttente');

        return redirect()->route('garage.rendez-vous.show', $rdv)->with('statut', match (true) {
            $rdv->status === StatutRendezVous::Proposition && $rdv->propositionEnAttente !== null => 'Autre date proposée au client : '.Format::date($rdv->propositionEnAttente->starts_at).', '.Format::heureRonde($rdv->propositionEnAttente->starts_at).'. Il l\'accepte ou la refuse dans son espace ; d\'ici là, les deux créneaux restent retenus.',
            default => 'Rendez-vous modifié.',
        });
    }

    /** Accepter la version AFFICHÉE (champ `version`) : si le client l'a changée entre-temps, on n'accepte rien (P3). */
    public function accepter(Request $request, Appointment $rdv): RedirectResponse
    {
        $version = $request->validate(['version' => ['required', 'string', 'size:40']])['version'];

        return $this->agir(fn () => TransitionRendezVous::accepter($rdv, $request->user('garage'), $version), 'Rendez-vous '.$rdv->ref.' accepté : il est confirmé.');
    }

    /** Retirer l'autre date proposée : le rendez-vous garde sa date d'origine (revue Pat, L5). */
    public function retirerProposition(Request $request, Appointment $rdv): RedirectResponse
    {
        return $this->agir(fn () => TransitionRendezVous::retirerProposition($rdv, $request->user('garage')), 'Autre date retirée : le rendez-vous garde sa date d\'origine.', true);
    }

    public function refuser(Request $request, Appointment $rdv): RedirectResponse
    {
        $motif = $this->motif($request, 'refus');

        return $this->agir(fn () => TransitionRendezVous::refuser($rdv, $request->user('garage'), $motif), 'Rendez-vous '.$rdv->ref.' refusé.', true);
    }

    public function annuler(Request $request, Appointment $rdv): RedirectResponse
    {
        $motif = $this->motif($request, 'annulation');

        return $this->agir(fn () => TransitionRendezVous::annulerParGarage($rdv, $request->user('garage'), $motif), 'Rendez-vous '.$rdv->ref.' annulé : le créneau est libéré.', true);
    }

    /** Kilométrage relevé (obligatoire s'il y a un véhicule) ; plus bas que le dernier connu : à confirmer. */
    public function terminer(Request $request, Appointment $rdv): RedirectResponse
    {
        $request->merge(['kilometrage' => is_string($request->input('kilometrage')) ? (preg_replace('/\s+/u', '', $request->input('kilometrage')) ?: null) : null]);
        $vehicule = $rdv->vehicle;
        $v = $request->validateWithBag('terminer', [
            'kilometrage' => [$vehicule ? 'required' : 'nullable', 'integer', 'between:0,2000000'],
            'vidange' => ['nullable', 'boolean'],
            'confirmer_km' => ['nullable', 'boolean'],
        ], ['kilometrage.required' => 'Indiquez le kilométrage relevé au compteur.'], ['kilometrage' => 'kilométrage']);

        $kilometrage = isset($v['kilometrage']) ? (int) $v['kilometrage'] : null;

        if ($vehicule && $kilometrage !== null && $vehicule->mileage !== null && $kilometrage < $vehicule->mileage && $rdv->estLeDernierRelevePossible() && ! $request->boolean('confirmer_km')) {
            throw ValidationException::withMessages([
                'kilometrage' => 'C\'est moins que le dernier relevé ('.number_format($vehicule->mileage, 0, ',', ' ').' km). Vérifiez le compteur, puis cochez « je confirme ».',
            ])->errorBag('terminer');
        }

        return $this->agir(fn () => TransitionRendezVous::terminer($rdv, $request->user('garage'), $kilometrage, $request->boolean('vidange')),
            'Rendez-vous '.$rdv->ref.' terminé'.($vehicule && $kilometrage !== null ? ' ; le véhicule est à jour' : '').'.', true);
    }

    public function absent(Request $request, Appointment $rdv): RedirectResponse
    {
        return $this->agir(fn () => TransitionRendezVous::marquerAbsent($rdv, $request->user('garage')), 'Client noté absent pour '.$rdv->ref.'.', true);
    }

    /** Aide du formulaire : heures libres d'un jour, dans les heures d'ouverture (sans préavis ni horizon). */
    public function heuresLibres(Request $request): JsonResponse
    {
        $v = $request->validate([
            'jour' => ['required', 'date_format:Y-m-d'],
            'duree' => ['required', 'integer', 'between:15,600'],
            'service' => ['required', 'string', 'exists:services,slug'],
            'rdv' => ['nullable', 'string'],
        ]);
        $jour = Carbon::createFromFormat('Y-m-d', $v['jour'])->startOfDay();
        $service = Service::query()->where('slug', $v['service'])->firstOrFail();
        $exclu = isset($v['rdv']) ? Appointment::query()->where('ref', $v['rdv'])->first() : null;
        $battement = $exclu && (int) $exclu->service_id === (int) $service->id ? $exclu->buffer_minutes : $service->buffer_minutes;

        return response()->json([
            'jour' => ucfirst(Format::date($jour)),
            'heures' => array_map(fn (Carbon $h) => ['valeur' => $h->format('H:i'), 'libelle' => Format::heureRonde($h)],
                CalculCreneaux::heuresLibresPourGarage((int) $v['duree'], $battement, $jour, $exclu)),
        ]);
    }

    // ---------------------------------------------------------------- outils

    /** Un paramètre attendu en texte : un tableau (`?q[]=`) vaut vide, jamais une erreur 500 (revue Pat, P15). */
    private function texte(Request $request, string $cle): string
    {
        $valeur = $request->query($cle);

        return is_string($valeur) ? $valeur : '';
    }

    private function clientReservable(string $ref): ?Client
    {
        return Client::query()->where('ref', $ref)->where('status', '!=', StatutClient::Desactive->value)->first();
    }

    /** @return array<string, mixed> */
    private function donneesFormulaire(Client $client, ?Appointment $rdv): array
    {
        $services = Service::query()->where('is_active', true)->ordonnes()->get();

        if ($rdv && ! $services->contains('id', $rdv->service_id)) {
            $services->push($rdv->service); // service désactivé depuis : il reste choisi
        }

        $vehicules = $client->vehicles()->get();

        if ($rdv?->vehicle && ! $vehicules->contains('id', $rdv->vehicle_id)) {
            $vehicules->push($rdv->vehicle); // mis à la corbeille par le client : il reste celui du rendez-vous (P8)
        }

        return [
            'client' => $client,
            'rdv' => $rdv?->loadMissing('propositionEnAttente'),
            'vehicules' => $vehicules,
            'services' => $services,
        ];
    }

    /** Motif d'un refus (`motif_refus`) ou d'une annulation (`motif_annulation`), chacun dans son sac d'erreurs. */
    private function motif(Request $request, string $sac): string
    {
        $champ = 'motif_'.$sac;

        return trim($request->validateWithBag($sac, [$champ => ['required', 'string', 'max:500']], [
            $champ.'.required' => 'Indiquez le motif : le client le verra dans son espace (et le recevra par courriel à l\'étape 6).',
        ], [$champ => 'motif'])[$champ]);
    }

    private function agir(callable $action, string $succes, bool $versLaFiche = false): RedirectResponse
    {
        try {
            $rdv = $action();
        } catch (TransitionInterdite $erreur) {
            return back()->with('erreur', $erreur->getMessage());
        }

        return ($versLaFiche ? redirect()->route('garage.rendez-vous.show', $rdv) : back())->with('statut', $succes);
    }

    private function horaireRefuse(\Throwable $erreur): RedirectResponse
    {
        if ($erreur instanceof HorsRegles) {
            return back()->withInput()->with('alertes', $erreur->alertes);
        }

        return back()->withInput()->withErrors(['heure' => $erreur->getMessage()]);
    }
}
