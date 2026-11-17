<?php

namespace App\Http\Controllers\Garage;

use App\Enums\StatutRendezVous;
use App\Exceptions\AucunChangement;
use App\Exceptions\CreneauPris;
use App\Exceptions\HorsRegles;
use App\Exceptions\TransitionInterdite;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Support\Format;
use App\Support\HeuresOuverture;
use App\Support\TransitionRendezVous;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Calendrier du garage (cahier M8, étape 5) — droit « Calendrier » : vues jour, semaine, mois et liste (FullCalendar,
 * licence MIT), couleur ET icône ET mot par statut, jours fermés et périodes bloquées visibles, glisser-déposer pour
 * déplacer (même choix « appliquer » ou « proposer » que la fiche, même porte, même version vue), clic sur un créneau
 * vide pour prendre un rendez-vous ou bloquer une période. Les données passent par un flux JSON, jamais par la page.
 */
class CalendrierController extends Controller
{
    public const VUES = ['jour' => 'timeGridDay', 'semaine' => 'timeGridWeek', 'mois' => 'dayGridMonth', 'liste' => 'listWeek'];

    /** Le flux ne sert pas plus de 62 jours à la fois (un mois affiché avec ses semaines entamées). */
    private const JOURS_MAX = 62;

    public function index(Request $request): View
    {
        $parJour = HeuresOuverture::parJour();
        $jour = $this->texte($request, 'jour');
        $vue = $this->texte($request, 'vue');

        // Heures d'ouverture au format FullCalendar (0 = dimanche) : le reste est grisé.
        $heures = [];
        foreach ($parJour as $iso => $plages) {
            foreach ($plages as [$ouverture, $fermeture]) {
                $heures[] = ['daysOfWeek' => [$iso % 7], 'startTime' => substr($ouverture, 0, 5), 'endTime' => substr($fermeture, 0, 5)];
            }
        }
        $ouvertures = collect($parJour)->flatten(1)->map(fn ($p) => substr($p[0], 0, 5));

        $utilisateur = $request->user('garage');

        return view('garage.calendrier.index', [
            'config' => [
                'flux' => route('garage.calendrier.evenements'),
                'deplacer' => route('garage.calendrier.deplacer', ['rdv' => '__REF__']),
                'nouveauRendezVous' => $utilisateur->can('rendez_vous') ? route('garage.rendez-vous.create') : null,
                'bloquer' => $utilisateur->can('fermetures') ? route('garage.fermetures') : null,
                'heuresOuverture' => $heures,
                'debutDefilement' => ($ouvertures->min() ?? '08:00').':00',
                'pas' => sprintf('00:%02d:00', min(60, (int) reglage('rdv.pas_minutes'))),
                'jour' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $jour) ? $jour : null,
                'vue' => self::VUES[$vue] ?? null,
                'csrf' => csrf_token(),
            ],
        ]);
    }

    /** Flux JSON pour FullCalendar : rendez-vous, autres dates proposées, périodes bloquées, entre `start` et `end`. */
    public function evenements(Request $request): JsonResponse
    {
        $v = $request->validate([
            'start' => ['required', 'string', 'max:40'],
            'end' => ['required', 'string', 'max:40'],
        ]);

        try {
            $debut = Carbon::parse($v['start'])->setTimezone(config('app.timezone'))->startOfDay();
            $fin = Carbon::parse($v['end'])->setTimezone(config('app.timezone'))->startOfDay();
        } catch (\Throwable) {
            abort(422, 'Dates illisibles.');
        }

        abort_if($fin->lte($debut) || $debut->diffInDays($fin) > self::JOURS_MAX, 422, 'Période refusée.');

        $peutOuvrir = $request->user('garage')->can('rendez_vous');
        $evenements = [];

        $rendezVous = Appointment::query()
            ->whereNotIn('status', [StatutRendezVous::Annule->value, StatutRendezVous::Refuse->value])
            ->where('starts_at', '<', $fin)->where('ends_at', '>', $debut)
            ->with(['client', 'service', 'vehicle', 'propositionEnAttente'])->orderBy('starts_at')->get();

        foreach ($rendezVous as $rdv) {
            $evenements[] = [
                'id' => $rdv->ref,
                'title' => ($rdv->client?->nomComplet() ?? 'Client supprimé').' · '.$rdv->service->name,
                'start' => $rdv->starts_at->format('Y-m-d\TH:i:s'),
                'end' => $rdv->ends_at->format('Y-m-d\TH:i:s'),
                'classNames' => ['rdv', 'rdv-'.$rdv->status->value],
                'editable' => $rdv->status->retientUnCreneau(),
                'url' => $peutOuvrir ? route('garage.rendez-vous.show', $rdv) : null,
                'extendedProps' => [
                    'type' => 'rendez_vous',
                    'ref' => $rdv->ref,
                    'statut' => $rdv->status->value,
                    'libelleStatut' => $rdv->status->libelle(),
                    'client' => $rdv->client?->nomComplet(),
                    'service' => $rdv->service->name,
                    'vehicule' => $rdv->vehicle?->nom(),
                    'ville' => $rdv->city,
                    'heures' => Format::heureRonde($rdv->starts_at).' à '.Format::heureRonde($rdv->ends_at),
                    'version' => $rdv->empreinte(),
                    'peutProposer' => (bool) $rdv->client?->peutRepondreEnLigne(),
                ],
            ];
        }

        $propositions = AppointmentProposal::query()->where('status', 'en_attente')
            ->whereHas('appointment', fn ($q) => $q->quiRetiennent())
            ->where('starts_at', '<', $fin)->where('ends_at', '>', $debut)
            ->with('appointment.client', 'appointment.service')->orderBy('starts_at')->get();

        foreach ($propositions as $proposition) {
            $rdv = $proposition->appointment;
            $evenements[] = [
                'id' => 'proposition-'.$rdv->ref,
                'title' => 'Proposé : '.($rdv->client?->nomComplet() ?? 'Client supprimé').' · '.$rdv->service->name,
                'start' => $proposition->starts_at->format('Y-m-d\TH:i:s'),
                'end' => $proposition->ends_at->format('Y-m-d\TH:i:s'),
                'classNames' => ['rdv', 'rdv-proposee'],
                'editable' => false,
                'url' => $peutOuvrir ? route('garage.rendez-vous.show', $rdv) : null,
                'extendedProps' => ['type' => 'proposition', 'ref' => $rdv->ref, 'statut' => 'proposition', 'libelleStatut' => 'Date proposée, en attente du client',
                    'client' => $rdv->client?->nomComplet(), 'service' => $rdv->service->name,
                    'heures' => Format::heureRonde($proposition->starts_at).' à '.Format::heureRonde($proposition->ends_at)],
            ];
        }

        foreach (BlockedPeriod::query()->where('starts_at', '<', $fin)->where('ends_at', '>', $debut)->orderBy('starts_at')->get() as $periode) {
            $evenements[] = [
                'id' => $periode->ref,
                'title' => 'Bloqué'.($periode->reason ? ' : '.$periode->reason : ''),
                'start' => $periode->starts_at->format('Y-m-d\TH:i:s'),
                'end' => $periode->ends_at->format('Y-m-d\TH:i:s'),
                'display' => 'background',
                'classNames' => ['periode-bloquee'],
                'extendedProps' => ['type' => 'periode', 'libelle' => $periode->libelle()],
            ];
        }

        return response()->json($evenements);
    }

    /**
     * Glisser-déposer (cahier M8) : la nouvelle heure, « appliquer » ou « proposer » (D14). Tout le reste du rendez-vous
     * est gardé tel quel. Réponses JSON : 200 fait, 422 alertes à confirmer, 409 refusé (conflit, version, statut).
     */
    public function deplacer(Request $request, Appointment $rdv): JsonResponse
    {
        $v = $request->validate([
            'debut' => ['required', 'date_format:Y-m-d H:i'],
            'mode' => ['required', 'in:appliquer,proposer'],
            'version' => ['required', 'string', 'size:40'],
            'message' => ['nullable', 'string', 'max:500'],
            'forcer' => ['nullable', 'boolean'],
        ]);

        try {
            $rdv = TransitionRendezVous::modifierParGarage($rdv, $request->user('garage'), [
                'service' => $rdv->service,
                'vehicule' => $rdv->vehicle,
                'adresse' => ['address_line' => $rdv->address_line, 'city' => $rdv->city, 'postal_code' => $rdv->postal_code],
                'debut' => Carbon::createFromFormat('Y-m-d H:i', $v['debut']),
                'duree' => $rdv->dureeMinutes(),
                'frais' => $rdv->travel_fee_cents,
                'notes_internes' => $rdv->internal_notes,
                'message' => isset($v['message']) ? (trim($v['message']) ?: null) : null,
            ], $v['mode'], $request->boolean('forcer'), $v['version']);
        } catch (HorsRegles $erreur) {
            return response()->json(['statut' => 'alertes', 'alertes' => $erreur->alertes], 422);
        } catch (AucunChangement $erreur) {
            return response()->json(['statut' => 'erreur', 'message' => $erreur->getMessage()], 409);
        } catch (CreneauPris|TransitionInterdite $erreur) {
            return response()->json(['statut' => 'erreur', 'message' => $erreur->getMessage()], 409);
        }

        $rdv->load('propositionEnAttente');
        $quand = fn ($date) => Format::date($date).', '.Format::heureRonde($date);

        return response()->json(['statut' => 'ok', 'message' => $rdv->status === StatutRendezVous::Proposition && $rdv->propositionEnAttente
            ? 'Autre date proposée à '.$rdv->client?->nomComplet().' : '.$quand($rdv->propositionEnAttente->starts_at).'. Les deux créneaux restent retenus jusqu\'à sa réponse.'
            : 'Rendez-vous '.$rdv->ref.' déplacé au '.$quand($rdv->starts_at).' et confirmé.']);
    }

    private function texte(Request $request, string $cle): string
    {
        $valeur = $request->query($cle);

        return is_string($valeur) ? $valeur : '';
    }
}
