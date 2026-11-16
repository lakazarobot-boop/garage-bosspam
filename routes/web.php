<?php

use App\Http\Controllers\Garage\ConnexionController;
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

Route::view('/activer', 'public.en-construction', [
    'titre' => 'Activer mon compte',
    'etape' => 1,
    'texte' => 'Vous avez reçu un code du garage ? La page d\'activation arrive bientôt.',
])->name('client.activer');

Route::middleware('guest:client')->group(function () {
    Route::view('/connexion', 'public.en-construction', [
        'titre' => 'Connexion à mon espace',
        'etape' => 1,
        'texte' => 'L\'espace client arrive bientôt : vous pourrez y suivre vos véhicules et vos rendez-vous.',
    ])->name('client.connexion');
});

Route::view('/confidentialite', 'public.en-construction', [
    'titre' => 'Politique de confidentialité',
    'etape' => 6,
    'texte' => 'La politique de confidentialité sera publiée avant la mise en ligne du site.',
])->name('confidentialite');

/*
|--------------------------------------------------------------------------
| Espace client (garde « client ») — étape 1
|--------------------------------------------------------------------------
*/

Route::middleware('auth:client')->prefix('mon-espace')->group(function () {
    Route::view('/', 'public.en-construction', [
        'titre' => 'Mon espace',
        'etape' => 1,
        'texte' => 'Votre espace client arrive bientôt.',
    ])->name('client.espace');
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
    });

    Route::middleware(['auth:garage', 'garage.actif'])->group(function () {
        Route::post('/deconnexion', [ConnexionController::class, 'destroy'])->name('deconnexion');

        Route::view('/', 'garage.tableau-de-bord')->name('tableau-de-bord');

        $sections = [
            ['a-traiter', 'a-traiter', 'rendez_vous', 'À traiter', 4, 'Les demandes de visiteurs, les rendez-vous en attente et les modifications des clients.'],
            ['calendrier', 'calendrier', 'calendrier', 'Calendrier', 5, 'Vos rendez-vous en vues jour, semaine, mois et liste, avec glisser-déposer.'],
            ['rendez-vous', 'rendez-vous', 'rendez_vous', 'Rendez-vous', 4, 'Accepter, refuser, modifier, proposer une autre date, terminer.'],
            ['clients', 'clients', 'clients', 'Clients', 1, 'Créer vos clients, leur code d\'activation et leur fiche complète.'],
            ['services', 'services', 'services', 'Services', 2, 'Vos services, leurs prix, leurs durées et leur mode de confirmation.'],
            ['parametres', 'parametres', 'parametres', 'Paramètres', 2, 'Heures d\'ouverture, périodes bloquées, taxes, frais de déplacement.'],
            ['employes', 'employes', 'employes', 'Employés', 1, 'Inviter vos employés et cocher leurs droits.'],
            ['journal', 'journal', 'journal', 'Journal d\'activité', 1, 'Qui a fait quoi, et quand.'],
        ];

        foreach ($sections as [$chemin, $nom, $capacite, $titre, $etape, $texte]) {
            Route::view('/'.$chemin, 'garage.section-en-construction', compact('titre', 'etape', 'texte'))
                ->middleware('can:'.$capacite)
                ->name($nom);
        }
    });
});
