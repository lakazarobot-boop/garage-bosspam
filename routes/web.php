<?php

use App\Http\Controllers\AvisController;
use App\Http\Controllers\Client\ActivationController;
use App\Http\Controllers\Client\ConnexionController as ConnexionClient;
use App\Http\Controllers\Client\DonneesController as DonneesClient;
use App\Http\Controllers\Client\EspaceController;
use App\Http\Controllers\Client\MotDePasseController as MotDePasseClient;
use App\Http\Controllers\Client\PhotoController;
use App\Http\Controllers\Client\ProfilController;
use App\Http\Controllers\Client\RendezVousController as RendezVousClient;
use App\Http\Controllers\Client\ReservationController;
use App\Http\Controllers\Client\VehiculeController;
use App\Http\Controllers\Garage\CalendrierController;
use App\Http\Controllers\Garage\ClientController;
use App\Http\Controllers\Garage\ConnexionController;
use App\Http\Controllers\Garage\ConservationController;
use App\Http\Controllers\Garage\DemandeController as DemandeGarage;
use App\Http\Controllers\Garage\DonneesClientController as DonneesClientGarage;
use App\Http\Controllers\Garage\EmployeController;
use App\Http\Controllers\Garage\FermetureController;
use App\Http\Controllers\Garage\HeuresController;
use App\Http\Controllers\Garage\InvitationController;
use App\Http\Controllers\Garage\JournalController;
use App\Http\Controllers\Garage\MotDePasseController as MotDePasseGarage;
use App\Http\Controllers\Garage\ParametresController;
use App\Http\Controllers\Garage\PhotoController as PhotoGarage;
use App\Http\Controllers\Garage\RendezVousController as RendezVousGarage;
use App\Http\Controllers\Garage\ServiceController;
use App\Http\Controllers\Garage\TableauDeBordController;
use App\Http\Controllers\Public\DemandeController as DemandePublique;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Pages publiques
|--------------------------------------------------------------------------
| Les pages marquées « en construction » existent pour que chaque lien de l'accueil mène quelque part ;
| elles seront remplacées à l'étape indiquée (cahier des charges § 10).
*/

Route::view('/', 'accueil')->name('accueil');

// Demande d'un visiteur (cahier M2) — étape 3
Route::get('/demande', [DemandePublique::class, 'create'])->name('demande');
Route::post('/demande', [DemandePublique::class, 'store'])->middleware('throttle:formulaires-sensibles')->name('demande.store');
Route::get('/demande/merci', [DemandePublique::class, 'merci'])->name('demande.merci');

// Politique de confidentialité (Loi 25) — étape 6 ; les durées viennent de config/conservation.php
Route::view('/confidentialite', 'public.confidentialite')->name('confidentialite');

/*
|--------------------------------------------------------------------------
| Client : activation par code, connexion, mot de passe oublié (cahier M4) — étape 1
|--------------------------------------------------------------------------
*/

// LCAP : arrêter les rappels de vidange depuis le lien signé d'un courriel, SANS connexion, que le client soit connecté
// ou non (revue Pat, étape 6, D1 : la route était dans « guest:client », un client connecté était renvoyé à son espace).
// Le lien ouvre une page de confirmation ; l'arrêt se fait par un bouton (POST) : un antivirus de messagerie qui
// pré-ouvre les liens ne coupe rien à l'insu du client.
Route::get('/rappels-vidange/{vehicule}/arreter', [AvisController::class, 'confirmerArretRappelsVidange'])
    ->middleware(['signed', 'throttle:20,1'])->name('rappels-vidange.arreter');
Route::post('/rappels-vidange/{vehicule}/arreter', [AvisController::class, 'arreterRappelsVidange'])
    ->middleware(['signed', 'throttle:20,1'])->name('rappels-vidange.arreter.confirmer');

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
    Route::get('/mon-espace', EspaceController::class)->name('client.espace');
    Route::post('/deconnexion', [ConnexionClient::class, 'destroy'])->name('client.deconnexion');

    // Espace client (cahier M5) — étape 3. Chaque référence est cherchée parmi les données DU client (404 sinon).
    Route::prefix('mon-espace')->name('client.')->group(function () {
        Route::get('/profil', [ProfilController::class, 'edit'])->name('profil');
        Route::put('/profil', [ProfilController::class, 'update'])->name('profil.update');
        Route::put('/profil/courriel', [ProfilController::class, 'courriel'])->middleware('throttle:formulaires-sensibles')->name('profil.courriel');
        Route::put('/profil/mot-de-passe', [ProfilController::class, 'motDePasse'])->middleware('throttle:formulaires-sensibles')->name('profil.mot-de-passe');

        Route::get('/vehicules', [VehiculeController::class, 'index'])->name('vehicules');
        Route::get('/vehicules/nouveau', [VehiculeController::class, 'create'])->name('vehicules.create');
        Route::post('/vehicules', [VehiculeController::class, 'store'])->name('vehicules.store');
        Route::get('/vehicules/{vehicule}', [VehiculeController::class, 'show'])->name('vehicules.show');
        Route::get('/vehicules/{vehicule}/modifier', [VehiculeController::class, 'edit'])->name('vehicules.edit');
        Route::put('/vehicules/{vehicule}', [VehiculeController::class, 'update'])->name('vehicules.update');
        Route::delete('/vehicules/{vehicule}', [VehiculeController::class, 'destroy'])->name('vehicules.destroy');
        Route::post('/vehicules/{vehicule}/photos', [VehiculeController::class, 'ajouterPhotos'])->name('vehicules.photos');
        Route::delete('/vehicules/{vehicule}/photos/{photo}', [VehiculeController::class, 'supprimerPhoto'])->name('vehicules.photos.destroy');
        Route::get('/photos/{photo}', PhotoController::class)->name('photo');

        // Rendez-vous (cahier M5, M6)
        Route::get('/rendez-vous', [RendezVousClient::class, 'index'])->name('rendez-vous');
        Route::get('/rendez-vous/nouveau', [ReservationController::class, 'nouvelle'])->name('reservation.nouvelle');
        Route::get('/rendez-vous/{rdv}', [RendezVousClient::class, 'show'])->name('rendez-vous.show');
        Route::get('/rendez-vous/{rdv}/modifier', [ReservationController::class, 'modifier'])->name('reservation.modifier');
        Route::post('/rendez-vous/{rdv}/annuler', [RendezVousClient::class, 'annuler'])->name('rendez-vous.annuler');
        Route::get('/avis', [AvisController::class, 'client'])->name('avis');
        // Loi 25 : mes données, demande de suppression
        Route::get('/profil/donnees', [DonneesClient::class, 'voir'])->name('donnees');
        Route::get('/profil/donnees.json', [DonneesClient::class, 'telecharger'])->name('donnees.json');
        Route::post('/profil/suppression', [DonneesClient::class, 'demanderSuppression'])->middleware('throttle:formulaires-sensibles')->name('suppression');
        Route::delete('/profil/suppression', [DonneesClient::class, 'annulerSuppression'])->name('suppression.annuler');
        Route::post('/rendez-vous/{rdv}/proposition/accepter', [RendezVousClient::class, 'accepterProposition'])->name('rendez-vous.proposition.accepter');
        Route::post('/rendez-vous/{rdv}/proposition/refuser', [RendezVousClient::class, 'refuserProposition'])->name('rendez-vous.proposition.refuser');
        Route::get('/reservation/{etape}', [ReservationController::class, 'etape'])
            ->whereIn('etape', ReservationController::ETAPES)->name('reservation.etape');
        Route::post('/reservation/{etape}', [ReservationController::class, 'enregistrer'])
            ->whereIn('etape', ReservationController::ETAPES)->name('reservation.enregistrer');
        Route::post('/reservation', [ReservationController::class, 'confirmer'])->name('reservation.confirmer');
    });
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

        // Loi 25 (modélisation § 5) — propriétaire seulement : exporter, supprimer définitivement un client
        Route::middleware('can:employes')->group(function () {
            Route::get('/clients/{client}/donnees.json', [DonneesClientGarage::class, 'exporter'])->name('clients.donnees');
            Route::delete('/clients/{client}', [DonneesClientGarage::class, 'detruire'])->name('clients.detruire');
            Route::get('/conservation', [ConservationController::class, 'index'])->name('conservation');
            Route::post('/conservation/{client}/garder', [ConservationController::class, 'garder'])->name('conservation.garder');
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

        // Demandes de visiteurs (cahier M2) — droit « Demandes et rendez-vous » ; convertir exige aussi « Clients »
        Route::middleware('can:rendez_vous')->group(function () {
            Route::get('/demandes', [DemandeGarage::class, 'index'])->name('demandes');
            Route::get('/demandes/{demande}', [DemandeGarage::class, 'show'])->name('demandes.show');
            Route::post('/demandes/{demande}/convertir', [DemandeGarage::class, 'convertir'])->name('demandes.convertir');
            Route::post('/demandes/{demande}/refuser', [DemandeGarage::class, 'refuser'])->name('demandes.refuser');
            Route::post('/demandes/{demande}/archiver', [DemandeGarage::class, 'archiver'])->name('demandes.archiver');
        });

        // Avis (cloche, cahier M12) — chacun les siens
        Route::get('/avis', [AvisController::class, 'garage'])->name('avis');
        Route::put('/avis/courriel', [AvisController::class, 'courriel'])->name('avis.courriel');

        // Rendez-vous (cahier M7, étape 4) — droit « Demandes et rendez-vous »
        Route::middleware('can:rendez_vous')->group(function () {
            Route::get('/a-traiter', [RendezVousGarage::class, 'aTraiter'])->name('a-traiter');
            Route::get('/rendez-vous', [RendezVousGarage::class, 'index'])->name('rendez-vous');
            Route::get('/rendez-vous/nouveau', [RendezVousGarage::class, 'create'])->name('rendez-vous.create');
            Route::post('/rendez-vous', [RendezVousGarage::class, 'store'])->name('rendez-vous.store');
            Route::get('/rendez-vous/heures-libres', [RendezVousGarage::class, 'heuresLibres'])->name('rendez-vous.heures-libres');
            Route::get('/rendez-vous/{rdv}', [RendezVousGarage::class, 'show'])->name('rendez-vous.show');
            Route::get('/rendez-vous/{rdv}/modifier', [RendezVousGarage::class, 'edit'])->name('rendez-vous.edit');
            Route::put('/rendez-vous/{rdv}', [RendezVousGarage::class, 'update'])->name('rendez-vous.update');
            Route::post('/rendez-vous/{rdv}/accepter', [RendezVousGarage::class, 'accepter'])->name('rendez-vous.accepter');
            Route::post('/rendez-vous/{rdv}/refuser', [RendezVousGarage::class, 'refuser'])->name('rendez-vous.refuser');
            Route::post('/rendez-vous/{rdv}/annuler', [RendezVousGarage::class, 'annuler'])->name('rendez-vous.annuler');
            Route::post('/rendez-vous/{rdv}/terminer', [RendezVousGarage::class, 'terminer'])->name('rendez-vous.terminer');
            Route::post('/rendez-vous/{rdv}/absent', [RendezVousGarage::class, 'absent'])->name('rendez-vous.absent');
            Route::post('/rendez-vous/{rdv}/retirer-proposition', [RendezVousGarage::class, 'retirerProposition'])->name('rendez-vous.retirer-proposition');
        });

        // Photos (véhicules, rendez-vous, demandes) : le contrôleur vérifie le droit selon ce à quoi la photo est jointe
        Route::get('/photos/{photo}', PhotoGarage::class)->name('photo');

        // Services (cahier M9) — droit « Services et prix »
        Route::middleware('can:services')->group(function () {
            Route::get('/services', [ServiceController::class, 'index'])->name('services');
            Route::get('/services/nouveau', [ServiceController::class, 'create'])->name('services.create');
            Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
            Route::get('/services/{service}/modifier', [ServiceController::class, 'edit'])->name('services.edit');
            Route::put('/services/{service}', [ServiceController::class, 'update'])->name('services.update');
            Route::post('/services/{service}/{sens}', [ServiceController::class, 'deplacer'])
                ->whereIn('sens', ['monter', 'descendre'])->name('services.deplacer');
            Route::post('/services/{service}/desactiver', [ServiceController::class, 'desactiver'])->name('services.desactiver');
            Route::post('/services/{service}/reactiver', [ServiceController::class, 'reactiver'])->name('services.reactiver');
        });

        // Paramètres (cahier M10) — droit « Paramètres »
        Route::middleware('can:parametres')->prefix('parametres')->name('parametres')->group(function () {
            Route::get('/', [ParametresController::class, 'index']);
            Route::get('/garage', [ParametresController::class, 'garage'])->name('.garage');
            Route::put('/garage', [ParametresController::class, 'enregistrerGarage'])->name('.garage.update');
            Route::get('/heures', [HeuresController::class, 'edit'])->name('.heures');
            Route::put('/heures', [HeuresController::class, 'update'])->name('.heures.update');
            Route::get('/rendez-vous', [ParametresController::class, 'regles'])->name('.regles');
            Route::put('/rendez-vous', [ParametresController::class, 'enregistrerRegles'])->name('.regles.update');
            Route::get('/frais-et-taxes', [ParametresController::class, 'fraisTaxes'])->name('.frais');
            Route::put('/frais-et-taxes', [ParametresController::class, 'enregistrerFraisTaxes'])->name('.frais.update');
            Route::post('/frais-et-taxes/tester', [ParametresController::class, 'testerAdresse'])->name('.frais.tester');
        });

        // Périodes bloquées — droit « Paramètres » OU « Calendrier » (modélisation § 5)
        Route::middleware('can:fermetures')->group(function () {
            Route::get('/fermetures', [FermetureController::class, 'index'])->name('fermetures');
            Route::post('/fermetures', [FermetureController::class, 'store'])->name('fermetures.store');
            Route::delete('/fermetures/{periode}', [FermetureController::class, 'destroy'])->name('fermetures.destroy');
        });

        // Calendrier (cahier M8, étape 5) — droit « Calendrier » : voir, déplacer (appliquer ou proposer)
        Route::middleware('can:calendrier')->prefix('calendrier')->name('calendrier')->group(function () {
            Route::get('/', [CalendrierController::class, 'index']);
            Route::get('/evenements', [CalendrierController::class, 'evenements'])->name('.evenements');
            Route::post('/rendez-vous/{rdv}/deplacer', [CalendrierController::class, 'deplacer'])->name('.deplacer');
        });
    });
});
