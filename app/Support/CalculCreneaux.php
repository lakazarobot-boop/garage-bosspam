<?php

namespace App\Support;

use App\Models\Appointment;
use App\Models\AppointmentProposal;
use App\Models\BlockedPeriod;
use App\Models\Service;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Créneaux libres (D6, modélisation § 4.1).
 *
 * 1. Entre maintenant + préavis et aujourd'hui + horizon.
 * 2. Dans les plages d'ouverture du jour (aucune plage = jour fermé).
 * 3. Occupé = rendez-vous qui retiennent un créneau (de leur début à leur fin + temps de route), propositions en
 *    attente, périodes bloquées.
 * 4. Candidats depuis l'ouverture, par pas réglable, tant que début + durée ≤ fermeture ; un candidat occupe
 *    [début, début + durée + temps de route[ et ne doit rien chevaucher. Un seul rendez-vous à la fois.
 * Un service suspendu n'a aucun créneau jusqu'à la fin de sa suspension (incluse), puis redevient réservable.
 */
final class CalculCreneaux
{
    /** Le temps de route le plus long accepté (ServiceRequest::battements) : borne la recherche des occupations. */
    private const BATTEMENT_MAX = 120;

    /**
     * @param  ?CarbonInterface  $jourSeul  ne calculer que ce jour-là (vérification avant d'écrire)
     * @return array<string, list<Carbon>> 'Y-m-d' => débuts libres, dans l'ordre
     */
    public static function pourService(Service $service, ?Appointment $exclu = null, ?CarbonInterface $jourSeul = null, ?CarbonInterface $maintenant = null, ?int $duree = null, ?int $battement = null): array
    {
        // Durée et temps de route : ceux du service, ou ceux d'un rendez-vous déplacé qui garde son service (le garage
        // a pu les changer — revue Pat, étape 4, P1).
        $duree ??= $service->duration_minutes;
        $battement ??= $service->buffer_minutes;
        $maintenant = Carbon::instance($maintenant ?? now());
        $plusTot = $maintenant->copy()->addHours((int) reglage('rdv.preavis_minimal_heures'));
        $dernierJour = $maintenant->copy()->startOfDay()->addDays((int) reglage('rdv.horizon_jours'));
        $pas = (int) reglage('rdv.pas_minutes');

        $debut = $jourSeul ? Carbon::instance($jourSeul)->startOfDay() : $maintenant->copy()->startOfDay();
        $fin = $jourSeul ? $debut->copy() : $dernierJour->copy();

        if ($debut->gt($dernierJour) || $fin->lt($maintenant->copy()->startOfDay())) {
            return $jourSeul ? [$debut->toDateString() => []] : [];
        }

        $occupations = self::occupations($debut, $fin->copy()->addDay(), $exclu);
        $resultat = [];

        foreach (HeuresOuverture::plagesEntre($debut, $fin) as $jour => $plages) {
            $libres = [];

            if (! $service->estSuspendu(Carbon::parse($jour))) {
                foreach ($plages as [$ouverture, $fermeture]) {
                    for ($candidat = $ouverture->copy(); $candidat->copy()->addMinutes($duree)->lte($fermeture); $candidat->addMinutes($pas)) {
                        if ($candidat->lt($plusTot)) {
                            continue;
                        }

                        $finOccupee = $candidat->copy()->addMinutes($duree + $battement);

                        if (! self::chevauche($candidat, $finOccupee, $occupations)) {
                            $libres[] = $candidat->copy();
                        }
                    }
                }
            }

            $resultat[$jour] = $libres;
        }

        return $resultat;
    }

    /** Le créneau qui commence à $debut est-il libre pour ce service ? (recalcul complet du jour, sous verrou) */
    public static function estLibre(Service $service, CarbonInterface $debut, ?Appointment $exclu = null, ?int $duree = null, ?int $battement = null): bool
    {
        $jour = self::pourService($service, $exclu, $debut, null, $duree, $battement)[$debut->toDateString()] ?? [];

        foreach ($jour as $libre) {
            if ($libre->equalTo($debut)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Intervalles occupés [début, fin[ qui touchent la période.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    public static function occupations(CarbonInterface $debut, CarbonInterface $fin, ?Appointment $exclu = null): array
    {
        $avecRoute = Carbon::instance($debut)->subMinutes(self::BATTEMENT_MAX);
        $occupations = [];

        $rendezVous = Appointment::query()->quiRetiennent()
            ->where('starts_at', '<', $fin)->where('ends_at', '>', $avecRoute)
            ->when($exclu, fn ($q) => $q->whereKeyNot($exclu->getKey()))
            ->get(['id', 'starts_at', 'ends_at', 'buffer_minutes']);

        foreach ($rendezVous as $rdv) {
            $occupations[] = [$rdv->starts_at->copy(), $rdv->finOccupee()];
        }

        // Seulement les propositions d'un rendez-vous qui retient encore un créneau (revue Pat, E4c).
        $propositions = AppointmentProposal::query()->where('status', 'en_attente')
            ->whereHas('appointment', fn ($q) => $q->quiRetiennent())
            ->where('starts_at', '<', $fin)->where('ends_at', '>', $avecRoute)
            ->when($exclu, fn ($q) => $q->where('appointment_id', '!=', $exclu->getKey()))
            ->with('appointment:id,buffer_minutes')
            ->get();

        foreach ($propositions as $proposition) {
            $occupations[] = [$proposition->starts_at->copy(), $proposition->ends_at->copy()->addMinutes($proposition->appointment?->buffer_minutes ?? 0)];
        }

        foreach (BlockedPeriod::query()->where('starts_at', '<', $fin)->where('ends_at', '>', $debut)->get(['starts_at', 'ends_at']) as $periode) {
            $occupations[] = [$periode->starts_at->copy(), $periode->ends_at->copy()];
        }

        return $occupations;
    }

    /**
     * Contrôle d'un horaire choisi par le GARAGE (décision du créateur, 2026-11-17 : « souple, avec alerte ») :
     * ni préavis ni horizon. Jour fermé, hors des heures, période bloquée ou service suspendu donnent des ALERTES,
     * que le garage peut confirmer. Un autre rendez-vous, ou une date proposée en attente, donne un CONFLIT : refusé.
     *
     * @return array{conflit: ?string, alertes: list<string>}
     */
    public static function controleGarage(Service $service, CarbonInterface $debut, int $duree, int $battement, ?Appointment $exclu = null): array
    {
        $debut = Carbon::instance($debut);
        $fin = $debut->copy()->addMinutes($duree);
        $finOccupee = $fin->copy()->addMinutes($battement);
        $avecRoute = $debut->copy()->subMinutes(self::BATTEMENT_MAX);

        $conflit = null;
        $autre = Appointment::query()->quiRetiennent()
            ->where('starts_at', '<', $finOccupee)->where('ends_at', '>', $avecRoute)
            ->when($exclu, fn ($q) => $q->whereKeyNot($exclu->getKey()))
            ->orderBy('starts_at')->get(['id', 'ref', 'starts_at', 'ends_at', 'buffer_minutes'])
            ->first(fn (Appointment $rdv) => $debut->lt($rdv->finOccupee()) && $rdv->starts_at->lt($finOccupee));

        if ($autre) {
            $conflit = $autre->ref.' ('.Format::date($autre->starts_at).', '.Format::heureRonde($autre->starts_at).')';
        } else {
            $proposition = AppointmentProposal::query()->where('status', 'en_attente')
                ->whereHas('appointment', fn ($q) => $q->quiRetiennent())
                ->where('starts_at', '<', $finOccupee)->where('ends_at', '>', $avecRoute)
                ->when($exclu, fn ($q) => $q->where('appointment_id', '!=', $exclu->getKey()))
                ->with('appointment:id,ref,buffer_minutes')->orderBy('starts_at')->get()
                ->first(fn (AppointmentProposal $p) => $debut->lt($p->ends_at->copy()->addMinutes($p->appointment?->buffer_minutes ?? 0)) && $p->starts_at->lt($finOccupee));

            if ($proposition) {
                $conflit = 'la date proposée pour '.$proposition->appointment->ref.' ('.Format::date($proposition->starts_at).', '.Format::heureRonde($proposition->starts_at).')';
            }
        }

        $alertes = [];

        // Permis pour consigner un travail déjà fait, mais jamais par mégarde (revue Pat, étape 4, P10).
        if ($debut->lte(now())) {
            $alertes[] = 'Cette heure est déjà passée : le rendez-vous servira à consigner un travail fait.';
        }

        $parJour = HeuresOuverture::parJour();
        $plages = HeuresOuverture::plagesLe($debut, $parJour);

        if ($plages === []) {
            $alertes[] = 'Le garage est fermé le '.$debut->copy()->locale('fr_CA')->isoFormat('dddd').'.';
        } elseif (! collect($plages)->contains(fn (array $plage) => $debut->gte($plage[0]) && $fin->lte($plage[1]))) {
            $alertes[] = 'En dehors des heures d\'ouverture de ce jour-là ('.HeuresOuverture::texte($parJour[$debut->isoWeekday()]).').';
        }

        foreach (BlockedPeriod::query()->where('starts_at', '<', $finOccupee)->where('ends_at', '>', $debut)->orderBy('starts_at')->get() as $periode) {
            $alertes[] = 'Pendant une période bloquée : '.$periode->libelle().'.';
        }

        if ($service->estSuspendu($debut)) {
            $alertes[] = 'Le service « '.$service->name.' » est suspendu jusqu\'au '.Format::date($service->suspended_until).'.';
        }

        return ['conflit' => $conflit, 'alertes' => $alertes];
    }

    /**
     * Heures libres d'un jour pour le GARAGE (aide à la saisie) : dans les heures d'ouverture, sans préavis ni
     * horizon, par le pas réglé ; à venir seulement.
     *
     * @return list<Carbon>
     */
    public static function heuresLibresPourGarage(int $duree, int $battement, CarbonInterface $jour, ?Appointment $exclu = null): array
    {
        $jour = Carbon::instance($jour)->startOfDay();
        $occupations = self::occupations($jour, $jour->copy()->addDay(), $exclu);
        $pas = (int) reglage('rdv.pas_minutes');
        $libres = [];

        foreach (HeuresOuverture::plagesLe($jour) as [$ouverture, $fermeture]) {
            for ($candidat = $ouverture->copy(); $candidat->copy()->addMinutes($duree)->lte($fermeture); $candidat->addMinutes($pas)) {
                if ($candidat->lte(now())) {
                    continue;
                }

                if (! self::chevauche($candidat, $candidat->copy()->addMinutes($duree + $battement), $occupations)) {
                    $libres[] = $candidat->copy();
                }
            }
        }

        return $libres;
    }

    /** @param  list<array{0: Carbon, 1: Carbon}>  $occupations */
    private static function chevauche(Carbon $debut, Carbon $fin, array $occupations): bool
    {
        foreach ($occupations as [$occupeDebut, $occupeFin]) {
            if ($debut->lt($occupeFin) && $occupeDebut->lt($fin)) {
                return true;
            }
        }

        return false;
    }
}
