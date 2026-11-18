<?php

/*
| Coordonnées publiques du garage (celles de garagebosspam.ca).
| Depuis l'étape 2, ce sont seulement les valeurs PAR DÉFAUT : le garage les change dans
| Paramètres > Le garage (table `settings`). Partout ailleurs, lire reglage('garage.telephone').
*/

return [
    // Attente maximale du verrou des créneaux (GET_LOCK), en secondes : au-delà, « choisissez de nouveau ».
    'verrou_secondes' => 10,

    'nom' => 'Garage Boss PAM',
    'nom_legal' => 'Boss PAM inc.',
    'accroche' => 'Électricité et mécanique générale',
    'telephone' => '438-935-6470',
    'telephone_lien' => '+14389356470',
    'courriel' => 'bospam2017@outlook.com',
    'zone' => 'Grand Montréal',

    /*
    | Version de la politique de confidentialité à laquelle on consent (demande, activation ; Loi 25).
    | Rédigée à l'étape 6 (/confidentialite). ⚠️ À faire VALIDER par le garage, responsable de ses
    | renseignements, avant toute donnée réelle. Changer une durée ou une pratique = nouvelle version.
    */
    'politique_version' => env('POLITIQUE_VERSION', 'v1-2026-11-17'),
    'politique_date' => '2026-11-17',

    /*
    | Démo sur test.afskills.com (étape 7a). Vides en local et en production.
    | - utilisateur / mot_de_passe : porte commune du site (App\Http\Middleware\ProtectionDemo) ;
    | - courriels_vers : TOUS les courriels partent à cette seule adresse (les comptes de démo ont des adresses
    |   fictives) ; jamais pris en compte en production.
    */
    'demo' => [
        'utilisateur' => env('DEMO_ACCES_UTILISATEUR', 'demo'),
        'mot_de_passe' => env('DEMO_ACCES_MOT_DE_PASSE'),
        'courriels_vers' => env('DEMO_COURRIELS_VERS'),
    ],
];
