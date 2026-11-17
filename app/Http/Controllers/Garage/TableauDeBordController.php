<?php

namespace App\Http\Controllers\Garage;

use App\Enums\StatutClient;
use App\Enums\StatutDemande;
use App\Enums\StatutRendezVous;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\HeuresOuverture;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Accueil du tableau de bord (modélisation § 8). Étape 1 : la carte « Codes non utilisés ».
 * Étape 2 : la carte « Avant d'ouvrir les réservations » (heures provisoires, services sans prix affiché).
 * Étape 4 : « La route du jour » (rendez-vous d'aujourd'hui dans l'ordre, adresse, itinéraire) et « À traiter ».
 * Étape 5 : « Cette semaine » (les 7 prochains jours : ouvert ou fermé, nombre de rendez-vous, lien vers le jour).
 */
class TableauDeBordController extends Controller
{
    public function __invoke(Request $request): View
    {
        $codes = null;

        if ($request->user('garage')->can('clients')) {
            $enAttente = Client::query()->where('status', StatutClient::Invite->value);

            $codes = [
                'total' => (clone $enAttente)->count(),
                'a_relancer' => (clone $enAttente)->where('access_code_generated_at', '<', now()->subDays(Client::JOURS_AVANT_RELANCE))->count(),
                'plus_anciens' => (clone $enAttente)->orderBy('access_code_generated_at')->limit(5)->get(),
            ];
        }

        $aRegler = [];
        $utilisateur = $request->user('garage');

        if ($utilisateur->can('parametres') && reglage('heures.confirmees_le') === null) {
            $aRegler[] = ['icone' => 'clock', 'texte' => 'Vos heures d\'ouverture sont provisoires : vérifiez-les et confirmez-les.', 'route' => 'garage.parametres.heures', 'lien' => 'Heures d\'ouverture'];
        }

        if ($utilisateur->can('services')) {
            $sansPrix = Service::query()->where('is_active', true)->where('show_price', false)->count();

            if ($sansPrix > 0) {
                $aRegler[] = ['icone' => 'wrench', 'texte' => $sansPrix.' '.($sansPrix > 1 ? 'services actifs n\'affichent' : 'service actif n\'affiche').' aucun prix ; les durées de départ sont provisoires.', 'route' => 'garage.services', 'lien' => 'Services'];
            }
        }

        $routeDuJour = null;
        $aTraiter = null;

        if ($utilisateur->can('rendez_vous')) {
            $routeDuJour = Appointment::query()->quiRetiennent()
                ->whereBetween('starts_at', [today(), today()->endOfDay()])
                ->with(['client', 'vehicle', 'service'])->orderBy('starts_at')->get();
            $aTraiter = [
                'rendez_vous' => Appointment::query()->where('status', StatutRendezVous::EnAttente->value)->count(),
                'demandes' => ServiceRequest::query()->where('status', StatutDemande::Nouvelle->value)->count(),
                'propositions' => Appointment::query()->where('status', StatutRendezVous::Proposition->value)->count(),
            ];
        }

        $semaine = null;

        if ($utilisateur->can('calendrier')) {
            $parJour = HeuresOuverture::parJour();
            $fin = today()->addDays(7);
            // Tous les rendez-vous du jour sauf annulés et refusés (terminés compris) ; les dates proposées à part
            // (elles retiennent un créneau) ; une période bloquée couvre la journée ENTIÈRE ou une partie (revue Pat, D4).
            $nombres = Appointment::query()->whereNotIn('status', [StatutRendezVous::Annule->value, StatutRendezVous::Refuse->value])
                ->where('starts_at', '>=', today())->where('starts_at', '<', $fin)
                ->selectRaw('DATE(starts_at) AS jour, COUNT(*) AS nombre')->groupBy('jour')->pluck('nombre', 'jour');
            $proposees = AppointmentProposal::query()->where('status', 'en_attente')->whereHas('appointment', fn ($q) => $q->quiRetiennent())
                ->where('starts_at', '>=', today())->where('starts_at', '<', $fin)
                ->selectRaw('DATE(starts_at) AS jour, COUNT(*) AS nombre')->groupBy('jour')->pluck('nombre', 'jour');
            $bloques = BlockedPeriod::query()->where('starts_at', '<', $fin)->where('ends_at', '>', today())->get(['starts_at', 'ends_at']);

            $semaine = collect(range(0, 6))->map(function (int $i) use ($parJour, $nombres, $proposees, $bloques) {
                $jour = today()->addDays($i);
                $lendemain = $jour->copy()->addDay();
                $touche = $bloques->filter(fn ($p) => $p->starts_at->lt($lendemain) && $p->ends_at->gt($jour));

                return [
                    'jour' => $jour,
                    'heures' => HeuresOuverture::texte($parJour[$jour->isoWeekday()]),
                    'ferme' => $parJour[$jour->isoWeekday()] === [],
                    'bloque' => match (true) {
                        $touche->contains(fn ($p) => $p->starts_at->lte($jour) && $p->ends_at->gte($lendemain)) => 'entier',
                        $touche->isNotEmpty() => 'partiel',
                        default => null,
                    },
                    'nombre' => (int) ($nombres[$jour->toDateString()] ?? 0),
                    'proposees' => (int) ($proposees[$jour->toDateString()] ?? 0),
                ];
            });
        }

        return view('garage.tableau-de-bord', compact('codes', 'aRegler', 'routeDuJour', 'aTraiter', 'semaine'));
    }
}
