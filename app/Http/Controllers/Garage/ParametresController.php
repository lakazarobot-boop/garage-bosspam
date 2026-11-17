<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Enums\Role;
use App\Enums\ZoneDeplacement;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\ClientRequest;
use App\Http\Requests\Garage\ParametresFraisTaxesRequest;
use App\Http\Requests\Garage\ParametresGarageRequest;
use App\Http\Requests\Garage\ParametresReglesRequest;
use App\Models\BlockedPeriod;
use App\Models\User;
use App\Support\Deplacement;
use App\Support\Estimation;
use App\Support\Format;
use App\Support\HeuresOuverture;
use App\Support\Journal;
use App\Support\Reglages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Paramètres du garage (cahier M10) — droit « Paramètres ». Une vue d'ensemble, puis une page par section.
 * Les heures (HeuresController) et les fermetures (FermetureController) ont leur propre contrôleur.
 */
class ParametresController extends Controller
{
    public function index(Request $request): View
    {
        return view('garage.parametres.index', [
            'reglages' => app(Reglages::class)->tous(),
            'heures' => HeuresOuverture::resume(),
            'fermetures' => BlockedPeriod::query()->aVenir()->orderBy('starts_at')->limit(3)->get(),
            'nombreFermetures' => BlockedPeriod::query()->aVenir()->count(),
            'responsableParDefaut' => User::query()->where('role', Role::Proprietaire->value)->value('name'),
        ]);
    }

    public function garage(): View
    {
        return view('garage.parametres.garage', [
            'reglages' => app(Reglages::class)->tous(),
            'responsableParDefaut' => User::query()->where('role', Role::Proprietaire->value)->value('name'),
        ]);
    }

    public function enregistrerGarage(ParametresGarageRequest $request): RedirectResponse
    {
        // Coordonnées et nom d'une personne : le journal garde les noms des champs, pas leur contenu.
        return $this->enregistrer($request, $request->reglages(), 'Le garage', ParametresGarageRequest::LIBELLES, false, 'garage.parametres.garage');
    }

    public function regles(): View
    {
        return view('garage.parametres.regles', ['reglages' => app(Reglages::class)->tous()]);
    }

    public function enregistrerRegles(ParametresReglesRequest $request): RedirectResponse
    {
        return $this->enregistrer($request, $request->reglages(), 'Règles des rendez-vous', ParametresReglesRequest::LIBELLES, true, 'garage.parametres.regles');
    }

    public function fraisTaxes(): View
    {
        $reglages = app(Reglages::class)->tous();
        $exemple = new Estimation(10_000, (int) $reglages['deplacement.frais_hors_ile_cents'], Estimation::tauxEnVigueur());

        return view('garage.parametres.frais-taxes', compact('reglages', 'exemple'));
    }

    public function enregistrerFraisTaxes(ParametresFraisTaxesRequest $request): RedirectResponse
    {
        return $this->enregistrer($request, $request->reglages(), 'Frais et taxes', ParametresFraisTaxesRequest::LIBELLES, true, 'garage.parametres.frais');
    }

    /** Outil « Tester une adresse » : montre au garage la zone et les frais que verra le client (étape 3). */
    public function testerAdresse(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'test_code_postal' => ['nullable', 'string', 'max:10'],
            'test_ville' => ['nullable', 'string', 'max:80'],
        ]);

        $codePostal = ClientRequest::normaliserCodePostal($donnees['test_code_postal'] ?? null);
        $ville = trim((string) ($donnees['test_ville'] ?? '')) ?: null;

        if ($codePostal === null && $ville === null) {
            return back()->withErrors(['test_code_postal' => 'Écrivez un code postal ou une ville.'])->withInput();
        }

        $zone = Deplacement::zone($codePostal, $ville);

        return back()->withInput()->with('zone_test', [
            'saisie' => implode(', ', array_filter([$codePostal, $ville])),
            'phrase' => Deplacement::phrase($zone),
            'gratuit' => $zone === ZoneDeplacement::Ile,
        ]);
    }

    /**
     * Enregistre une section, la consigne au journal (section + champs, et les valeurs si elles ne sont pas
     * personnelles) et revient sur la page avec un message.
     *
     * @param  array<string, mixed>  $valeurs
     * @param  array<string, string>  $libelles
     */
    private function enregistrer(Request $request, array $valeurs, string $section, array $libelles, bool $avecValeurs, string $route): RedirectResponse
    {
        $changees = app(Reglages::class)->enregistrer($valeurs);

        if ($changees === []) {
            return redirect()->route($route)->with('statut', 'Aucun changement à enregistrer.');
        }

        $details = [
            'section' => $section,
            'champs' => array_values(array_map(fn (string $cle) => $libelles[$cle] ?? $cle, array_keys($changees))),
        ];

        if ($avecValeurs) {
            foreach ($changees as $cle => [$avant, $apres]) {
                $details['valeurs'][$libelles[$cle] ?? $cle] = self::lisible($cle, $avant).' → '.self::lisible($cle, $apres);
            }
        }

        Journal::consigner($request->user('garage'), ActionJournal::ParametresModifies, null, $details);

        return redirect()->route($route)->with('statut', $section.' : modifications enregistrées.');
    }

    private static function lisible(string $cle, mixed $valeur): string
    {
        return match (true) {
            $valeur === null => 'aucun',
            is_bool($valeur) => $valeur ? 'oui' : 'non',
            str_ends_with($cle, '_cents') => Format::montant((int) $valeur),
            str_ends_with($cle, '_taux') => Format::taux((int) $valeur),
            str_ends_with($cle, '_heures') => $valeur.' h',
            str_ends_with($cle, '_jours') => $valeur.' jours',
            str_ends_with($cle, '_minutes') => Format::duree((int) $valeur),
            default => (string) $valeur,
        };
    }
}
