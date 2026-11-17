<?php

namespace App\Support;

use App\Models\WorkingHour;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Heures d'ouverture (cahier M10, modélisation § 2.2) : plusieurs plages par jour (pause du dîner),
 * aucune plage = jour fermé. Jours numérotés comme ISO 8601 : 1 = lundi … 7 = dimanche.
 */
final class HeuresOuverture
{
    public const JOURS = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

    /** Nombre de plages proposées par jour dans le formulaire (une journée continue, ou deux avec une pause). */
    public const PLAGES_PAR_JOUR = 2;

    /** @return array<int, list<array{0: string, 1: string}>> jour => [['08:00', '12:00'], …] */
    public static function parJour(): array
    {
        $jours = array_fill_keys(array_keys(self::JOURS), []);

        foreach (WorkingHour::query()->orderBy('day_of_week')->orderBy('opens_at')->get() as $plage) {
            $jours[$plage->day_of_week][] = [substr($plage->opens_at, 0, 5), substr($plage->closes_at, 0, 5)];
        }

        return $jours;
    }

    /**
     * Plages d'un jour donné, en dates complètes (pour le calcul des créneaux, étape 3).
     * Passer $parJour (déjà lu) pour plusieurs jours de suite.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    public static function plagesLe(CarbonInterface $jour, ?array $parJour = null): array
    {
        $date = $jour->copy()->startOfDay();
        $parJour ??= self::parJour();

        return array_map(fn (array $plage) => [
            Carbon::parse($date->toDateString().' '.$plage[0]),
            Carbon::parse($date->toDateString().' '.$plage[1]),
        ], $parJour[$date->isoWeekday()]);
    }

    /**
     * Plages de chaque jour d'une période, en UNE lecture de la table (revue Pat : pas une requête par jour).
     *
     * @return array<string, list<array{0: Carbon, 1: Carbon}>> 'Y-m-d' => plages
     */
    public static function plagesEntre(CarbonInterface $debut, CarbonInterface $fin): array
    {
        $parJour = self::parJour();
        $resultat = [];

        for ($jour = $debut->copy()->startOfDay(); $jour->lte($fin); $jour = $jour->addDay()) {
            $resultat[$jour->toDateString()] = self::plagesLe($jour, $parJour);
        }

        return $resultat;
    }

    /**
     * Remplace toutes les plages (dans une transaction : jamais d'état à moitié écrit).
     *
     * @param  array<int, list<array{0: string, 1: string}>>  $parJour
     */
    public static function enregistrer(array $parJour): void
    {
        DB::transaction(function () use ($parJour) {
            WorkingHour::query()->delete();
            $maintenant = now();

            foreach ($parJour as $jour => $plages) {
                foreach ($plages as [$debut, $fin]) {
                    WorkingHour::query()->insert([
                        'day_of_week' => $jour,
                        'opens_at' => $debut.':00',
                        'closes_at' => $fin.':00',
                        'created_at' => $maintenant,
                        'updated_at' => $maintenant,
                    ]);
                }
            }
        });
    }

    /** « 8 h à 12 h et 13 h à 18 h », ou « fermé ». */
    public static function texte(array $plages): string
    {
        if ($plages === []) {
            return 'fermé';
        }

        return implode(' et ', array_map(fn (array $p) => Format::heureCourte($p[0]).' à '.Format::heureCourte($p[1]), $plages));
    }

    /**
     * Semaine résumée en regroupant les jours consécutifs identiques :
     * [['jours' => 'Mardi au samedi', 'heures' => '8 h à 18 h', 'ferme' => false], …]
     *
     * @return list<array{jours: string, heures: string, ferme: bool}>
     */
    public static function resume(?array $parJour = null): array
    {
        $parJour ??= self::parJour();
        $groupes = [];

        foreach ($parJour as $jour => $plages) {
            $dernier = array_key_last($groupes);

            if ($dernier !== null && $groupes[$dernier]['plages'] === $plages) {
                $groupes[$dernier]['jusqua'] = $jour;
            } else {
                $groupes[] = ['depuis' => $jour, 'jusqua' => $jour, 'plages' => $plages];
            }
        }

        return array_map(function (array $groupe) {
            $premier = self::JOURS[$groupe['depuis']];
            $etendue = $groupe['jusqua'] - $groupe['depuis'];
            $jours = match (true) {
                $etendue === 0 => $premier,
                $etendue === 1 => $premier.' et '.self::JOURS[$groupe['jusqua']],
                default => $premier.' au '.self::JOURS[$groupe['jusqua']],
            };

            return ['jours' => ucfirst($jours), 'heures' => self::texte($groupe['plages']), 'ferme' => $groupe['plages'] === []];
        }, $groupes);
    }
}
