<?php

namespace App\Http\Controllers\Garage;

use App\Enums\ActionJournal;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Support\Conservation;
use App\Support\Journal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Page « Conservation » (modélisation § 2.5) — propriétaire seulement : le calendrier des durées, ce qui arrive bientôt
 * (demandes de suppression, comptes avisés), et les derniers passages des tâches, en nombres.
 */
class ConservationController extends Controller
{
    public function index(): View
    {
        $c = config('conservation');

        return view('garage.parametres.conservation', [
            'duree' => $c,
            'suppressions' => Client::query()->whereNotNull('deletion_requested_at')->orderBy('deletion_requested_at')->get(['ref', 'first_name', 'last_name', 'deletion_requested_at']),
            'avises' => Client::query()->whereNotNull('retention_notice_sent_at')->whereNull('deletion_requested_at')->orderBy('retention_notice_sent_at')->get(['ref', 'first_name', 'last_name', 'status', 'retention_notice_sent_at']),
            'bientot' => Client::query()->whereNull('retention_notice_sent_at')
                ->whereRaw('COALESCE(last_activity_at, created_at) <= ?', [now()->subMonths($c['compte_inactif_mois'])->addDays($c['avis_jours_avant'] + 30)])->count(),
            'passages' => DB::table('retention_runs')->orderByDesc('id')->limit(10)->get()
                ->map(fn ($p) => ['tache' => $p->task, 'le' => Carbon::parse($p->started_at), 'nombres' => json_decode($p->counts, true) ?: [], 'erreurs' => $p->errors ? json_decode($p->errors, true) : []]),
            'statistiques' => DB::table('monthly_stats')->selectRaw('month, SUM(count) AS total')->groupBy('month')->orderByDesc('month')->limit(12)->get(),
        ]);
    }

    /**
     * Un client avisé a répondu (courriel, téléphone) : le garage garde son dossier. Seule issue pour un client qui
     * ne peut pas se connecter, invité ou désactivé (revue Pat, étape 6, D8).
     */
    public function garder(Request $request, Client $client): RedirectResponse
    {
        abort_if($client->retention_notice_sent_at === null || $client->deletion_requested_at !== null, 404);

        Conservation::garder($client);
        Journal::consigner($request->user('garage'), ActionJournal::ClientDossierGarde, $client);

        return redirect()->route('garage.conservation')->with('statut', 'Dossier gardé : '.$client->nomComplet().' repart pour '.config('conservation.compte_inactif_mois').' mois.');
    }
}
