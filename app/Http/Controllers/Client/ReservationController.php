<?php

namespace App\Http\Controllers\Client;

use App\Enums\ZoneDeplacement;
use App\Exceptions\AucunChangement;
use App\Exceptions\CreneauPris;
use App\Exceptions\PlafondAtteint;
use App\Exceptions\RendezVousNonModifiable;
use App\Exceptions\SuppressionEnCours;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ClientRequest;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use App\Support\CalculCreneaux;
use App\Support\Deplacement;
use App\Support\Estimation;
use App\Support\Format;
use App\Support\PiecesJointes;
use App\Support\TransitionRendezVous;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Prise de rendez-vous en cinq étapes (cahier M6) : service, véhicule, adresse, date et heure, récapitulatif.
 * Pages rendues par le serveur, une étape à la fois : le parcours marche sans JavaScript et se teste simplement.
 * Le brouillon vit dans la session (clé `reservation`) ; il sert aussi à MODIFIER un rendez-vous (clé `rdv`).
 * Rien n'est écrit avant « Confirmer » : le créneau est alors revérifié sous verrou (TransitionRendezVous).
 */
class ReservationController extends Controller
{
    public const ETAPES = ['service', 'vehicule', 'adresse', 'date', 'recapitulatif'];

    public const PHOTOS_MAX = 3;

    private const CLE = 'reservation';

    public function nouvelle(Request $request): RedirectResponse
    {
        // Suppression du compte demandée (revue Pat, étape 6, D9), puis plafond atteint : on le dit AVANT les cinq
        // étapes. La porte les revérifie sous verrou à « Confirmer ».
        if ($request->user('client')->deletion_requested_at !== null) {
            $request->session()->forget(self::CLE);

            return redirect()->route('client.rendez-vous')->with('erreur', SuppressionEnCours::pourLeClient()->getMessage());
        }

        if ($request->user('client')->plafondAtteint()) {
            $request->session()->forget(self::CLE);

            return redirect()->route('client.rendez-vous')->with('erreur', PlafondAtteint::phrase());
        }

        $request->session()->put(self::CLE, ['rdv' => null]);

        return redirect()->route('client.reservation.etape', 'service');
    }

    public function modifier(Request $request, string $rdv): RedirectResponse
    {
        $rdv = $this->sien($request, $rdv);

        if (! $rdv->modifiableParLeClient()) {
            return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('erreur', (new RendezVousNonModifiable)->getMessage());
        }

        $request->session()->put(self::CLE, [
            'rdv' => $rdv->ref,
            'service' => $rdv->service->slug,
            'vehicule' => $rdv->vehicle?->ref,
            'adresse' => ['address_line' => $rdv->address_line, 'city' => $rdv->city, 'postal_code' => $rdv->postal_code],
            'debut' => $rdv->starts_at->format('Y-m-d H:i'),
            'notes' => $rdv->client_notes,
        ]);

        return redirect()->route('client.reservation.etape', 'recapitulatif');
    }

    public function etape(Request $request, string $etape): View|RedirectResponse
    {
        $brouillon = $request->session()->get(self::CLE);

        if (! is_array($brouillon)) {
            return redirect()->route('client.reservation.nouvelle');
        }

        $manquante = $this->premiereEtapeManquante($request, $brouillon);
        if ($manquante !== null && array_search($etape, self::ETAPES, true) > array_search($manquante, self::ETAPES, true)) {
            return redirect()->route('client.reservation.etape', $manquante);
        }

        $client = $request->user('client');
        $donnees = ['etape' => $etape, 'brouillon' => $brouillon, 'client' => $client, 'enModification' => $brouillon['rdv'] !== null];
        $service = $this->service($brouillon);

        if ($etape === 'recapitulatif') {
            $recapitulatif = $this->donneesRecapitulatif($request, $brouillon, $service);
            $request->session()->put(self::CLE.'.empreinte', $this->empreinte($recapitulatif));
        }

        return view('client.reservation.'.$etape, $donnees + match ($etape) {
            'service' => ['services' => Service::query()->where('is_active', true)->ordonnes()->get(),
                'dernierJour' => today()->addDays((int) reglage('rdv.horizon_jours'))],
            'vehicule' => ['vehicules' => $client->vehicles()->get()],
            'adresse' => ['adresse' => $brouillon['adresse'] ?? ['address_line' => $client->address_line, 'city' => $client->city, 'postal_code' => $client->postal_code]],
            'date' => $this->donneesDate($request, $brouillon, $service),
            'recapitulatif' => $recapitulatif,
        });
    }

    public function enregistrer(Request $request, string $etape): RedirectResponse
    {
        $brouillon = $request->session()->get(self::CLE);
        if (! is_array($brouillon)) {
            return redirect()->route('client.reservation.nouvelle');
        }

        $manquante = $this->premiereEtapeManquante($request, $brouillon);
        if ($manquante !== null && array_search($etape, self::ETAPES, true) > array_search($manquante, self::ETAPES, true)) {
            return redirect()->route('client.reservation.etape', $manquante); // revue Pat, D6a : jamais d'étape hors ordre
        }

        $client = $request->user('client');
        $brouillon = match ($etape) {
            'service' => $this->choisirService($request, $brouillon),
            'vehicule' => $this->choisirVehicule($request, $brouillon, $client),
            'adresse' => $this->choisirAdresse($request, $brouillon, $client),
            'date' => $this->choisirDate($request, $brouillon),
            'recapitulatif' => $brouillon,
        };
        $request->session()->put(self::CLE, $brouillon);

        return redirect()->route('client.reservation.etape', $this->premiereEtapeManquante($request, $brouillon) ?? 'recapitulatif');
    }

    public function confirmer(Request $request): RedirectResponse
    {
        $brouillon = $request->session()->get(self::CLE);
        if (! is_array($brouillon) || $this->premiereEtapeManquante($request, $brouillon) !== null) {
            return redirect()->route('client.reservation.nouvelle');
        }

        $request->merge(['notes' => is_string($request->input('notes')) ? (trim($request->input('notes')) ?: null) : null]);
        $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.self::PHOTOS_MAX],
            'photos.*' => PiecesJointes::regles(),
        ], [
            'photos.max' => 'Trois photos au plus.',
            'photos.*.mimes' => 'Photos JPEG, PNG, WebP ou iPhone (HEIC) seulement.',
            'photos.*.max' => 'Une photo dépasse 10 Mo.',
        ]);

        $client = $request->user('client');
        $service = $this->service($brouillon);
        $vehicule = $client->vehicles()->where('ref', $brouillon['vehicule'])->first();
        $debut = Carbon::createFromFormat('Y-m-d H:i', $brouillon['debut']);

        // Le prix, les frais, les taxes ou la durée ont-ils changé depuis l'affichage du récapitulatif ? (revue Pat, D2)
        if (($brouillon['empreinte'] ?? null) !== $this->empreinte($this->donneesRecapitulatif($request, $brouillon, $service))) {
            return redirect()->route('client.reservation.etape', 'recapitulatif')
                ->with('erreur', 'Le prix ou la durée de ce service vient de changer : vérifiez le récapitulatif avant de confirmer.');
        }

        try {
            $rdv = $brouillon['rdv']
                ? TransitionRendezVous::modifierParClient($this->sien($request, $brouillon['rdv']), $service, $vehicule, $brouillon['adresse'], $debut, $request->input('notes'))
                : TransitionRendezVous::reserver($client, $service, $vehicule, $brouillon['adresse'], $debut, $request->input('notes'));
        } catch (CreneauPris $erreur) {
            unset($brouillon['debut']);
            $request->session()->put(self::CLE, $brouillon);

            return redirect()->route('client.reservation.etape', ['date', 'jour' => $debut->toDateString()])->with('erreur', $erreur->getMessage());
        } catch (PlafondAtteint|SuppressionEnCours $erreur) {
            $request->session()->forget(self::CLE);

            return redirect()->route('client.rendez-vous')->with('erreur', $erreur->getMessage());
        } catch (AucunChangement $erreur) {
            $request->session()->forget(self::CLE);

            return redirect()->route('client.rendez-vous.show', $brouillon['rdv'])->with('statut', $erreur->getMessage());
        } catch (RendezVousNonModifiable $erreur) {
            $request->session()->forget(self::CLE);

            return redirect()->route('client.rendez-vous.show', $brouillon['rdv'])->with('erreur', $erreur->getMessage());
        }

        foreach ($request->file('photos', []) as $fichier) {
            PiecesJointes::enregistrer($fichier, $rdv);
        }

        $request->session()->forget(self::CLE);

        return redirect()->route('client.rendez-vous.show', $rdv->ref)->with('statut', match (true) {
            $brouillon['rdv'] !== null => 'Rendez-vous modifié. Il repasse en attente : le garage va le confirmer.',
            $rdv->status->value === 'confirme' => 'C\'est noté : votre rendez-vous est confirmé.',
            default => 'Demande envoyée : le garage va confirmer votre rendez-vous.',
        });
    }

    // ---------------------------------------------------------------- étapes

    private function choisirService(Request $request, array $brouillon): array
    {
        $request->validate(['service' => ['required', 'string', Rule::exists('services', 'slug')->where('is_active', true)]],
            ['service.required' => 'Choisissez un service.', 'service.exists' => 'Ce service n\'est plus proposé.']);

        if (($brouillon['service'] ?? null) !== $request->input('service')) {
            unset($brouillon['debut']); // une autre durée : le créneau est à rechoisir
        }

        return ['service' => $request->input('service')] + $brouillon;
    }

    private function choisirVehicule(Request $request, array $brouillon, Client $client): array
    {
        if ($request->input('action') === 'ajouter') {
            $request->merge([
                'nouveau_mileage' => is_string($request->input('nouveau_mileage')) ? preg_replace('/\s+/u', '', $request->input('nouveau_mileage')) : null,
                'nouveau_year' => $request->input('nouveau_year') ?: null,
            ]);
            $v = $request->validate([
                'nouveau_make' => ['required', 'string', 'max:60'],
                'nouveau_model' => ['required', 'string', 'max:60'],
                'nouveau_year' => ['nullable', 'integer', 'between:1900,2050'],
                'nouveau_mileage' => ['required', 'integer', 'between:0,2000000'],
            ], [], ['nouveau_make' => 'marque', 'nouveau_model' => 'modèle', 'nouveau_year' => 'année', 'nouveau_mileage' => 'kilométrage']);

            $vehicule = $client->vehicles()->create([
                'make' => trim($v['nouveau_make']), 'model' => trim($v['nouveau_model']),
                'year' => $v['nouveau_year'] === null ? null : (int) $v['nouveau_year'], 'mileage' => (int) $v['nouveau_mileage'],
            ]);

            return ['vehicule' => $vehicule->ref] + $brouillon;
        }

        $request->validate(['vehicule' => ['required', 'string', Rule::in($client->vehicles()->pluck('ref')->all())]],
            ['vehicule.required' => 'Choisissez le véhicule, ou ajoutez-le.', 'vehicule.in' => 'Choisissez un de vos véhicules.']);

        return ['vehicule' => $request->input('vehicule')] + $brouillon;
    }

    private function choisirAdresse(Request $request, array $brouillon, Client $client): array
    {
        $request->merge(['postal_code' => ClientRequest::normaliserCodePostal($request->input('postal_code'))]);
        $v = $request->validate([
            'address_line' => ['required', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:80'],
            'postal_code' => ['required', 'string', 'regex:/^[ABCEGHJ-NPRSTVXY]\d[ABCEGHJ-NPRSTV-Z] \d[ABCEGHJ-NPRSTV-Z]\d$/'],
        ], ['postal_code.regex' => 'Le code postal doit ressembler à H2X 1Y4.'], ['address_line' => 'adresse', 'city' => 'ville', 'postal_code' => 'code postal']);

        $adresse = array_map(fn ($valeur) => trim(preg_replace('/\s+/u', ' ', $valeur)), $v);

        if ($request->boolean('par_defaut')) {
            $client->forceFill($adresse)->save();
        }

        return ['adresse' => $adresse] + $brouillon;
    }

    private function choisirDate(Request $request, array $brouillon): array
    {
        $request->validate(['debut' => ['required', 'date_format:Y-m-d H:i']], ['debut.required' => 'Choisissez une heure.']);
        $debut = Carbon::createFromFormat('Y-m-d H:i', $request->input('debut'));

        [$duree, $battement] = $this->dureeGardee($request, $brouillon, $this->service($brouillon));

        if (! CalculCreneaux::estLibre($this->service($brouillon), $debut, $this->rdvEnCours($request, $brouillon), $duree, $battement)) {
            throw ValidationException::withMessages(['debut' => 'Ce créneau n\'est plus libre. Choisissez-en un autre.']);
        }

        return ['debut' => $debut->format('Y-m-d H:i')] + $brouillon;
    }

    // ---------------------------------------------------------------- données des vues

    private function donneesDate(Request $request, array $brouillon, Service $service): array
    {
        [$duree, $battement] = $this->dureeGardee($request, $brouillon, $service);
        $creneaux = CalculCreneaux::pourService($service, $this->rdvEnCours($request, $brouillon), null, null, $duree, $battement);
        $jours = array_keys($creneaux);
        $choisi = $request->query('jour');
        $choisi = is_string($choisi) && isset($creneaux[$choisi]) ? $choisi
            : (isset($brouillon['debut']) && isset($creneaux[substr($brouillon['debut'], 0, 10)]) ? substr($brouillon['debut'], 0, 10)
            : (collect($creneaux)->filter()->keys()->first()));

        // Deux semaines à la fois, à partir de la quinzaine du jour choisi.
        $page = max(0, (int) $request->query('page', $choisi ? intdiv((int) array_search($choisi, $jours, true), 14) : 0));
        $pages = (int) ceil(count($jours) / 14);

        return [
            'service' => $service,
            'creneaux' => $creneaux,
            'joursAffiches' => array_slice($jours, $page * 14, 14),
            'page' => min($page, max($pages - 1, 0)),
            'pages' => $pages,
            'jourChoisi' => $choisi,
            'zone' => Deplacement::phrase(Deplacement::zone($brouillon['adresse']['postal_code'] ?? null, $brouillon['adresse']['city'] ?? null)),
        ];
    }

    /**
     * Ce que montre le récapitulatif. En modification, les montants FIGÉS du rendez-vous restent (même service :
     * prix, taux et durée d'origine ; même zone : frais d'origine), comme le fera TransitionRendezVous (revue Pat, D3).
     */
    private function donneesRecapitulatif(Request $request, array $brouillon, Service $service): array
    {
        $zone = Deplacement::zone($brouillon['adresse']['postal_code'], $brouillon['adresse']['city']);
        $debut = Carbon::createFromFormat('Y-m-d H:i', $brouillon['debut']);
        $rdv = $this->rdvEnCours($request, $brouillon);
        $memeService = $rdv && (int) $rdv->service_id === (int) $service->id;

        $typePrix = $memeService ? $rdv->price_type : $service->price_type;
        $prix = $memeService ? ($rdv->price_shown && $rdv->price_type->demandeUnMontant() ? $rdv->price_cents : null) : $service->montantAffiche();
        $taux = $memeService ? $rdv->tax_rates : Estimation::tauxEnVigueur();
        $frais = $rdv && $rdv->travel_zone === $zone ? $rdv->travel_fee_cents : Deplacement::frais($zone);
        $duree = $memeService ? (int) $rdv->starts_at->diffInMinutes($rdv->ends_at) : $service->duration_minutes;

        return [
            'service' => $service,
            'vehicule' => $request->user('client')->vehicles()->where('ref', $brouillon['vehicule'])->first(),
            'debut' => $debut,
            'fin' => $debut->copy()->addMinutes($duree),
            'zone' => $zone,
            'phraseZone' => $frais !== null && $zone === ZoneDeplacement::HorsIle
                ? 'Hors de l\'île : frais de déplacement de '.Format::montant($frais)
                : Deplacement::phrase($zone),
            'typePrix' => $typePrix,
            'estimation' => new Estimation($prix, $frais, $taux),
        ];
    }

    /** Empreinte de ce qui a été montré : type et montant du prix, frais, taux, durée. */
    private function empreinte(array $recapitulatif): string
    {
        $e = $recapitulatif['estimation'];

        return sha1(json_encode([$recapitulatif['typePrix']->value, $e->prixServiceCents, $e->fraisDeplacementCents, $e->taux,
            $recapitulatif['debut']->diffInMinutes($recapitulatif['fin'])]));
    }

    // ---------------------------------------------------------------- outils

    private function premiereEtapeManquante(Request $request, array $brouillon): ?string
    {
        $service = isset($brouillon['service']) ? Service::query()->where('slug', $brouillon['service'])->where('is_active', true)->first() : null;
        $vehiculeOk = isset($brouillon['vehicule']) && $request->user('client')->vehicles()->where('ref', $brouillon['vehicule'])->exists();

        return match (true) {
            $service === null => 'service',
            ! $vehiculeOk => 'vehicule',
            ! isset($brouillon['adresse']) => 'adresse',
            ! isset($brouillon['debut']) => 'date',
            default => null,
        };
    }

    private function service(array $brouillon): ?Service
    {
        return isset($brouillon['service']) ? Service::query()->where('slug', $brouillon['service'])->first() : null;
    }

    /**
     * En modification, si le service ne change pas : la durée et le temps de route du rendez-vous (le garage a pu les
     * changer), sinon ceux du service (null, null). Revue Pat, étape 4, P1.
     *
     * @return array{0: ?int, 1: ?int}
     */
    private function dureeGardee(Request $request, array $brouillon, ?Service $service): array
    {
        $rdv = $this->rdvEnCours($request, $brouillon);

        return $rdv && $service && (int) $rdv->service_id === (int) $service->id ? [$rdv->dureeMinutes(), $rdv->buffer_minutes] : [null, null];
    }

    private function rdvEnCours(Request $request, array $brouillon): ?Appointment
    {
        return $brouillon['rdv'] ? $this->sien($request, $brouillon['rdv']) : null;
    }

    private function sien(Request $request, string $ref): Appointment
    {
        return $request->user('client')->appointments()->where('ref', $ref)->firstOrFail();
    }
}
