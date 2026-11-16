<?php

use App\Http\Controllers\Client\ActivationController;
use App\Http\Controllers\Client\ConnexionController as ConnexionClient;
use App\Http\Controllers\Client\MotDePasseController as MotDePasseClient;
use App\Http\Controllers\Garage\ClientController;
use App\Http\Controllers\Garage\ConnexionController;
use App\Http\Controllers\Garage\EmployeController;
use App\Http\Controllers\Garage\InvitationController;
use App\Http\Controllers\Garage\JournalController;
use App\Http\Controllers\Garage\MotDePasseController as MotDePasseGarage;
use App\Http\Controllers\Garage\TableauDeBordController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pages publiques
|--------------------------------------------------------------------------
| Les pages marquées « en construction » existent pour que chaque lien de l'accueil mène quelque part ;
| elles seront remplacées à l'étape indiquée (cahier des charges § 10).
*/

Route::view('/', 'accueil')->name('accueil');

Route::view('/demande', 'public.en-construction', [
    'titre' => 'Demande de rendez-vous ou de soumission',
    'etape' => 3,
    'texte' => 'Le formulaire de demande arrive bientôt. En attendant, appelez-nous : nous prenons votre demande au téléphone.',
])->name('demande');

Route::view('/confidentialite', 'public.en-construction', [
    'titre' => 'Politique de confidentialité',
    'etape' => 6,
    'texte' => 'La politique de confidentialité sera publiée avant la mise en ligne du site.',
])->name('confidentialite');

/*
|--------------------------------------------------------------------------
| Client : activation par code, connexion, mot de passe oublié (cahier M4) — étape 1
|--------------------------------------------------------------------------
*/

Route::middleware('guest:client')->group(function () {
    Route::get('/activer', [ActivationController::class, 'code'])->name('client.activer');
    Route::post('/activer', [ActivationController::class, 'verifierCode'])->name('client.activer.code');
    Route::get('/activer/compte', [ActivationController::class, 'compte'])->name('client.activer.compte');
    Route::post('/activer/compte', [ActivationController::class, 'activer'])->name('client.activer.enregistrer');

    Route::get('/connexion', [ConnexionClient::class, 'create'])->name('client.connexion');
    Route::post('/connexion', [ConnexionClient::class, 'store'])->name('client.connexion.store');

    Route::get('/mot-de-passe-oublie', [MotDePasseClient::class, 'demande'])->name('client.mot-de-passe.demande');
    Route::post('/mot-de-passe-oublie', [MotDePasseClient::class, 'envoyer'])
        ->middleware('throttle:formulaires-sensibles')->name('client.mot-de-passe.envoyer');
    Route::get('/mot-de-passe/{jeton}', [MotDePasseClient::class, 'formulaire'])->name('client.mot-de-passe.reinitialiser');
    Route::post('/mot-de-passe', [MotDePasseClient::class, 'reinitialiser'])
        ->middleware('throttle:formulaires-sensibles')->name('client.mot-de-passe.enregistrer');
});

// auth.session : changer son mot de passe ferme les autres sessions ouvertes (revue Pat, 2026-11-16).
Route::middleware(['auth:client', 'client.actif', 'auth.session'])->group(function () {
    Route::view('/mon-espace', 'client.espace')->name('client.espace');
    Route::post('/deconnexion', [ConnexionClient::class, 'destroy'])->name('client.deconnexion');
});

/*
|--------------------------------------------------------------------------
| Tableau de bord du garage (garde « garage »)
|--------------------------------------------------------------------------
| Chaque section est protégée par la capacité correspondante (modélisation § 5) :
| masquer un lien ne suffit pas, la route refuse elle-même (403).
*/

Route::prefix('garage')->name('garage.')->group(function () {
    Route::middleware('guest:garage')->group(function () {
        Route::get('/connexion', [ConnexionController::class, 'create'])->name('connexion');
        Route::post('/connexion', [ConnexionController::class, 'store'])->name('connexion.store');

        Route::get('/mot-de-passe-oublie', [MotDePasseGarage::class, 'demande'])->name('mot-de-passe.demande');
        Route::post('/mot-de-passe-oublie', [MotDePasseGarage::class, 'envoyer'])
            ->middleware('throttle:formulaires-sensibles')->name('mot-de-passe.envoyer');
        Route::get('/mot-de-passe/{jeton}', [MotDePasseGarage::class, 'formulaire'])->name('mot-de-passe.reinitialiser');
        Route::post('/mot-de-passe', [MotDePasseGarage::class, 'reinitialiser'])
            ->middleware('throttle:formulaires-sensibles')->name('mot-de-passe.enregistrer');

        Route::get('/invitation/{jeton}', [InvitationController::class, 'formulaire'])->name('invitation');
        Route::post('/invitation', [InvitationController::class, 'accepter'])
            ->middleware('throttle:formulaires-sensibles')->name('invitation.accepter');
    });

    Route::middleware(['auth:garage', 'garage.actif', 'auth.session'])->group(function () {
        Route::post('/deconnexion', [ConnexionController::class, 'destroy'])->name('deconnexion');

        Route::get('/', TableauDeBordController::class)->name('tableau-de-bord');

        // Clients (cahier M3) — droit « Clients »
        Route::middleware('can:clients')->group(function () {
            Route::get('/clients', [ClientController::class, 'index'])->name('clients');
            Route::get('/clients/nouveau', [ClientController::class, 'create'])->name('clients.create');
            Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
            Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
            Route::get('/clients/{client}/modifier', [ClientController::class, 'edit'])->name('clients.edit');
            Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
            Route::post('/clients/{client}/code', [ClientController::class, 'regenererCode'])->name('clients.code');
            Route::post('/clients/{client}/envoyer-acces', [ClientController::class, 'envoyerAcces'])->name('clients.envoyer-acces');
            Route::get('/clients/{client}/fiche-acces', [ClientController::class, 'ficheAcces'])->name('clients.fiche-acces');
            Route::post('/clients/{client}/desactiver', [ClientController::class, 'desactiver'])->name('clients.desactiver');
            Route::post('/clients/{client}/reactiver', [ClientController::class, 'reactiver'])->name('clients.reactiver');
        });

        // Employés et droits (cahier M11) — propriétaire seulement
        Route::middleware('can:employes')->group(function () {
            Route::get('/employes', [EmployeController::class, 'index'])->name('employes');
            Route::get('/employes/nouveau', [EmployeController::class, 'create'])->name('employes.create');
            Route::post('/employes', [EmployeController::class, 'store'])->name('employes.store');
            Route::get('/employes/{employe}/modifier', [EmployeController::class, 'edit'])->name('employes.edit');
            Route::put('/employes/{employe}', [EmployeController::class, 'update'])->name('employes.update');
            Route::post('/employes/{employe}/invitation', [EmployeController::class, 'renvoyerInvitation'])->name('employes.invitation');
            Route::post('/employes/{employe}/desactiver', [EmployeController::class, 'desactiver'])->name('employes.desactiver');
            Route::post('/employes/{employe}/reactiver', [EmployeController::class, 'reactiver'])->name('employes.reactiver');
        });

        // Journal d'activité (cahier M11) — propriétaire seulement
        Route::get('/journal', [JournalController::class, 'index'])->middleware('can:journal')->name('journal');

        // Sections des étapes suivantes
        $sections = [
            ['a-traiter', 'rendez_vous', 'À traiter', 4, 'Les demandes de visiteurs, les rendez-vous en attente et les modifications des clients.'],
            ['calendrier', 'calendrier', 'Calendrier', 5, 'Vos rendez-vous en vues jour, semaine, mois et liste, avec glisser-déposer.'],
            ['rendez-vous', 'rendez_vous', 'Rendez-vous', 4, 'Accepter, refuser, modifier, proposer une autre date, terminer.'],
            ['services', 'services', 'Services', 2, 'Vos services, leurs prix, leurs durées et leur mode de confirmation.'],
            ['parametres', 'parametres', 'Paramètres', 2, 'Heures d\'ouverture, périodes bloquées, taxes, frais de déplacement.'],
        ];

        foreach ($sections as [$chemin, $capacite, $titre, $etape, $texte]) {
            Route::view('/'.$chemin, 'garage.section-en-construction', compact('titre', 'etape', 'texte'))
                ->middleware('can:'.$capacite)
                ->name($chemin);
        }
    });
});
