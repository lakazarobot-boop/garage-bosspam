<?php

use App\Models\Client;
use App\Notifications\Client\AvisPolitique;
use App\Support\Conservation;
use App\Support\Porte;
use App\Support\Rappels;
use App\Support\TransitionRendezVous;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
    if (! Rappels::vidangePeutPartir()) {
        $this->warn('Adresse postale du garage manquante (Paramètres → Le garage) : aucun rappel de vidange envoyé (LCAP).');

        return;
    }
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

// Loi 25, politique section 9 (revue Pat, étape 6, D15) : AVANT un changement important de la politique, le garage
// avise ses clients par courriel. Lancée à la main, jamais planifiée : c'est le garage qui juge le changement important.
// Étapes : publier la nouvelle version (config garage.politique_version et politique_date = date d'effet), puis
//   php artisan politique:annoncer-changement "Ce qui change, en une ou deux phrases"            (compte seulement)
//   php artisan politique:annoncer-changement "Ce qui change, en une ou deux phrases" --envoyer  (envoie)
// Un client n'est avisé qu'une fois par version (`clients.policy_notified_version`) ; un courriel en échec est
// réessayé au passage suivant. Le passage est consigné en nombres (page « Conservation »).
Artisan::command('politique:annoncer-changement {resume : Ce qui change, en une ou deux phrases} {--envoyer : Envoyer (sinon : compte seulement)}', function () {
    $resume = trim((string) $this->argument('resume'));
    $version = (string) config('garage.politique_version');

    if (mb_strlen($resume) < 10 || mb_strlen($resume) > 500) {
        $this->error('Le résumé doit compter de 10 à 500 caractères.');

        return 1;
    }

    $clients = Client::query()->whereNotNull('privacy_policy_version')->where('privacy_policy_version', '!=', $version)
        ->where(fn ($q) => $q->whereNull('policy_notified_version')->orWhere('policy_notified_version', '!=', $version))
        ->whereNull('deletion_requested_at')->get();

    if (! $this->option('envoyer')) {
        $this->info($clients->count().' client(s) à aviser de la version '.$version.'. Relancer avec --envoyer pour envoyer.');

        return 0;
    }

    $debut = now();
    $envoyes = 0;
    $echecs = 0;
    foreach ($clients as $client) {
        try {
            $client->notify(new AvisPolitique($resume));
        } catch (Throwable $erreur) {
            $echecs++;
            Log::error('Avis de politique non parti', ['client' => $client->ref, 'erreur' => Porte::sansCourriel(mb_substr($erreur->getMessage(), 0, 300))]);

            continue;
        }
        $client->forceFill(['policy_notified_version' => $version])->saveQuietly();
        $envoyes++;
    }

    DB::table('retention_runs')->insert([
        'task' => 'politique:annoncer-changement', 'counts' => json_encode(['avis_politique' => $envoyes] + ($echecs ? ['avis_en_echec' => $echecs] : [])),
        'errors' => $echecs ? json_encode([$echecs.' avis non parti(s) : relancer la commande.'], JSON_UNESCAPED_UNICODE) : null,
        'started_at' => $debut, 'finished_at' => now(),
    ]);
    $this->info($envoyes.' client(s) avisé(s)'.($echecs ? ', '.$echecs.' en échec (relancer la commande)' : '').'.');

    return $echecs ? 1 : 0;
})->purpose('Avise les clients par courriel d\'un changement important de la politique de confidentialité');

// Jetons « mot de passe oublié » expirés (60 min) : leur clé est le courriel (revue Pat, étape 6, D4).
Schedule::command('auth:clear-resets clients')->dailyAt('04:15');
Schedule::command('auth:clear-resets users')->dailyAt('04:20');
