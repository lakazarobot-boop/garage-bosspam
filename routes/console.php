<?php

use App\Support\Conservation;
use App\Support\Rappels;
use App\Support\TransitionRendezVous;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
 * Tâches planifiées. Chez l'hébergeur (étape 7), une seule entrée cron : `* * * * * php artisan schedule:run`.
 * En local : `php artisan schedule:work`.
 */

// Propositions du garage restées sans réponse et dont la date est passée (modélisation § 3) : le rendez-vous repasse
// « en attente » dans la boîte « À traiter ».
Artisan::command('rendez-vous:expirer-propositions', function () {
    $nombre = TransitionRendezVous::expirerPropositions();
    $this->info($nombre === 0 ? 'Aucune proposition à faire tomber.' : $nombre.' proposition(s) tombée(s).');
})->purpose('Fait tomber les autres dates proposées restées sans réponse, une fois leur date passée');

Schedule::command('rendez-vous:expirer-propositions')->everyFifteenMinutes()->withoutOverlapping();

// N° 12 (modélisation § 7) : rappel la VEILLE, aux rendez-vous confirmés, à l'heure réglée (17 h par défaut).
// Toutes les heures : rattrape un passage manqué ; `reminder_sent_at` empêche un second envoi.
Artisan::command('rendez-vous:rappels', function () {
    $this->info(Rappels::veille().' rappel(s) de la veille.');
})->purpose('Envoie le rappel de la veille aux rendez-vous confirmés de demain');

// N° 14 : rappel de vidange, seulement aux véhicules dont le client l'a demandé (LCAP), une fois par cycle.
Artisan::command('vidange:rappels', function () {
    $this->info(Rappels::vidange().' rappel(s) de vidange.');
})->purpose('Envoie les rappels de vidange consentis');

Schedule::command('rendez-vous:rappels')->hourly()->withoutOverlapping();
Schedule::command('vidange:rappels')->dailyAt('10:00')->withoutOverlapping();

// Conservation (cahier § 7.1, modélisation § 2.5) : avis à 35 mois, puis destructions — chaque nuit, journalisées
// en nombres seulement (table retention_runs, page « Conservation »).
Artisan::command('confidentialite:aviser', function () {
    $resultat = Conservation::aviser();
    $this->info(json_encode($resultat['counts']).($resultat['errors'] ? ' ; erreurs : '.count($resultat['errors']) : ''));
})->purpose('Avise les clients sans activité depuis 35 mois');

Artisan::command('confidentialite:purger', function () {
    $resultat = Conservation::purger();
    $this->info(json_encode($resultat['counts']).($resultat['errors'] ? ' ; erreurs : '.count($resultat['errors']) : ''));
})->purpose('Détruit ce dont la durée de conservation est passée');

Schedule::command('confidentialite:aviser')->dailyAt('03:30')->withoutOverlapping();
Schedule::command('confidentialite:purger')->dailyAt('04:00')->withoutOverlapping();
