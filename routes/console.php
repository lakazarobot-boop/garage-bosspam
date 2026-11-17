<?php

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
