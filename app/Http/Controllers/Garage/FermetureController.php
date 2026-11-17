<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\FermetureRequest;
use App\Models\Appointment;
use App\Models\BlockedPeriod;
use App\Support\Format;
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
        $periode = $request->periode();

        // Des rendez-vous déjà pris dans la période ? Les montrer et demander une confirmation (revue Pat, E4d) :
        // bloquer n'annule rien, le garage doit les reprendre un par un.
        $deja = Appointment::query()->quiRetiennent()
            ->where('starts_at', '<', $periode['ends_at'])->where('ends_at', '>', $periode['starts_at'])
            ->with('service')->orderBy('starts_at')->get();

        if ($deja->isNotEmpty() && ! $request->boolean('bloquer_quand_meme')) {
            return back()->withInput()->with('conflits', $deja->map(fn (Appointment $rdv) => [
                'ref' => $rdv->ref,
                'quand' => ucfirst(Format::date($rdv->starts_at)).', '.Format::heureRonde($rdv->starts_at),
                'service' => $rdv->service->name,
                'statut' => $rdv->status->libelle(),
            ])->all());
        }

        $periode = BlockedPeriod::create($periode + ['created_by_user_id' => $request->user('garage')->id]);
        Journal::consigner($request->user('garage'), ActionJournal::FermetureAjoutee, $periode, ['periode' => $periode->libelle()]);

        return redirect()->route('garage.fermetures')->with('statut', 'Période bloquée : '.$periode->libelle().'. Aucun client ne pourra réserver pendant ce temps.'
            .($deja->isNotEmpty() ? ' '.$deja->count().' rendez-vous déjà pris restent à reprendre avec les clients : '.$deja->pluck('ref')->implode(', ').'.' : ''));
    }

    public function destroy(Request $request, BlockedPeriod $periode): RedirectResponse
    {
        $libelle = $periode->libelle();
        Journal::consigner($request->user('garage'), ActionJournal::FermetureSupprimee, $periode, ['periode' => $libelle]);
        $periode->delete();

        return redirect()->route('garage.fermetures')->with('statut', 'Période débloquée : '.$libelle.'.');
    }
}
