<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\HeuresRequest;
use App\Support\HeuresOuverture;
use App\Support\Journal;
use App\Support\Reglages;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Heures d'ouverture (cahier M10) — droit « Paramètres ». */
class HeuresController extends Controller
{
    public function edit(): View
    {
        return view('garage.parametres.heures', [
            'parJour' => HeuresOuverture::parJour(),
            'confirmeesLe' => reglage('heures.confirmees_le'),
        ]);
    }

    public function update(HeuresRequest $request): RedirectResponse
    {
        $avant = HeuresOuverture::parJour();
        $apres = $request->parJour();
        $premiereFois = reglage('heures.confirmees_le') === null;

        // La première validation vaut confirmation des heures provisoires, même sans changement.
        app(Reglages::class)->enregistrer(['heures.confirmees_le' => reglage('heures.confirmees_le') ?? today()->toDateString()]);

        $valeurs = [];
        foreach (HeuresOuverture::JOURS as $numero => $nom) {
            if ($avant[$numero] !== $apres[$numero]) {
                $valeurs[ucfirst($nom)] = HeuresOuverture::texte($avant[$numero]).' → '.HeuresOuverture::texte($apres[$numero]);
            }
        }

        if ($valeurs === [] && ! $premiereFois) {
            return redirect()->route('garage.parametres.heures')->with('statut', 'Aucun changement à enregistrer.');
        }

        HeuresOuverture::enregistrer($apres);
        Journal::consigner($request->user('garage'), ActionJournal::HeuresModifiees, null, array_filter([
            'champs' => array_keys($valeurs),
            'valeurs' => $valeurs,
            'confirmation' => $premiereFois ? true : null,
        ]));

        return redirect()->route('garage.parametres.heures')->with('statut', $valeurs === []
            ? 'Heures confirmées : elles serviront au calcul des créneaux.'
            : 'Heures d\'ouverture enregistrées.');
    }
}
