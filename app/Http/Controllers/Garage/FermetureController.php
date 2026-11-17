<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\FermetureRequest;
use App\Models\BlockedPeriod;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Périodes bloquées (cahier M10, modélisation § 5) — droit « Paramètres » OU « Calendrier ».
 * Le journal garde les dates, jamais le motif (texte libre : il pourrait nommer un client).
 */
class FermetureController extends Controller
{
    public function index(): View
    {
        return view('garage.parametres.fermetures', [
            'periodes' => BlockedPeriod::query()->aVenir()->with('auteur')->orderBy('starts_at')->get(),
        ]);
    }

    public function store(FermetureRequest $request): RedirectResponse
    {
        $periode = BlockedPeriod::create($request->periode() + ['created_by_user_id' => $request->user('garage')->id]);
        Journal::consigner($request->user('garage'), ActionJournal::FermetureAjoutee, $periode, ['periode' => $periode->libelle()]);

        return redirect()->route('garage.fermetures')->with('statut', 'Période bloquée : '.$periode->libelle().'. Aucun client ne pourra réserver pendant ce temps.');
    }

    public function destroy(Request $request, BlockedPeriod $periode): RedirectResponse
    {
        $libelle = $periode->libelle();
        Journal::consigner($request->user('garage'), ActionJournal::FermetureSupprimee, $periode, ['periode' => $libelle]);
        $periode->delete();

        return redirect()->route('garage.fermetures')->with('statut', 'Période débloquée : '.$libelle.'.');
    }
}
