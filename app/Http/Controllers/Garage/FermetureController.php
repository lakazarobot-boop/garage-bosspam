<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Http\Requests\Garage\FermetureRequest;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Support\DateSaisie;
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
    /**
     * Venant du calendrier (étape 5, clic sur un créneau vide), le formulaire arrive prérempli :
     * `?type=plage&date=…&debut=HH:MM&fin=HH:MM`, ou `?type=jours&date=…&au=…` (plusieurs jours). Toute autre valeur
     * est ignorée : date qui n'existe pas, date passée (revue Pat, étape 5, D3 et D10).
     */
    public function index(Request $request): View
    {
        $texte = fn (string $cle) => is_string($request->query($cle)) ? $request->query($cle) : '';
        $jour = fn (string $cle) => ($d = DateSaisie::jour($texte($cle))) && $d->gte(today()) ? $d->toDateString() : null;
        $date = $jour('date') ?? today()->toDateString();
        $au = $jour('au');
        $heure = fn (string $cle, string $defaut) => DateSaisie::heure($texte($cle)) ?? $defaut;

        return view('garage.parametres.fermetures', [
            'periodes' => BlockedPeriod::query()->aVenir()->with('auteur')->orderBy('starts_at')->get(),
            'prerempli' => [
                'type' => in_array($texte('type'), ['jours', 'plage'], true) ? $texte('type') : 'jours',
                'date' => $date,
                'date_fin' => $au !== null && $au >= $date ? $au : $date,
                'heure_debut' => $heure('debut', '13:00'),
                'heure_fin' => $heure('fin', '17:00'),
            ],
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

        // … et les autres dates PROPOSÉES qui attendent la réponse d'un client (revue Pat, étape 4, P5).
        $proposees = AppointmentProposal::query()->where('status', 'en_attente')
            ->whereHas('appointment', fn ($q) => $q->quiRetiennent())
            ->where('starts_at', '<', $periode['ends_at'])->where('ends_at', '>', $periode['starts_at'])
            ->with('appointment.service')->orderBy('starts_at')->get();

        if (($deja->isNotEmpty() || $proposees->isNotEmpty()) && ! $request->boolean('bloquer_quand_meme')) {
            return back()->withInput()->with('conflits', $deja->map(fn (Appointment $rdv) => [
                'ref' => $rdv->ref,
                'quand' => ucfirst(Format::date($rdv->starts_at)).', '.Format::heureRonde($rdv->starts_at),
                'service' => $rdv->service->name,
                'statut' => $rdv->status->libelle(),
            ])->concat($proposees->map(fn (AppointmentProposal $p) => [
                'ref' => $p->appointment->ref,
                'quand' => ucfirst(Format::date($p->starts_at)).', '.Format::heureRonde($p->starts_at),
                'service' => $p->appointment->service->name,
                'statut' => 'autre date proposée, en attente du client',
            ]))->all());
        }

        $periode = BlockedPeriod::create($periode + ['created_by_user_id' => $request->user('garage')->id]);
        Journal::consigner($request->user('garage'), ActionJournal::FermetureAjoutee, $periode, ['periode' => $periode->libelle()]);

        return redirect()->route('garage.fermetures')->with('statut', 'Période bloquée : '.$periode->libelle().'. Aucun client ne pourra réserver pendant ce temps.'
            .($deja->isNotEmpty() ? ' '.$deja->count().' rendez-vous déjà pris restent à reprendre avec les clients : '.$deja->pluck('ref')->implode(', ').'.' : '')
            .($proposees->isNotEmpty() ? ' Autres dates proposées dans la période (le client ne pourra plus les accepter) : '.$proposees->map(fn ($p) => $p->appointment->ref)->implode(', ').'.' : ''));
    }

    public function destroy(Request $request, BlockedPeriod $periode): RedirectResponse
    {
        $libelle = $periode->libelle();
        Journal::consigner($request->user('garage'), ActionJournal::FermetureSupprimee, $periode, ['periode' => $libelle]);
        $periode->delete();

        return redirect()->route('garage.fermetures')->with('statut', 'Période débloquée : '.$libelle.'.');
    }
}
