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
    | Référencement (App\Http\Middleware\AccesPrive) : faux = « noindex » sur chaque page (site d'essai, poste).
    | Vrai seulement sur le domaine du client, le jour du transfert.
    */
    'indexable' => (bool) env('SITE_INDEXABLE', false),

    /*
    | Accès privé facultatif (identifiant et mot de passe communs devant tout le site) : vide = site ouvert.
    */
    'acces_prive' => [
        'utilisateur' => env('ACCES_PRIVE_UTILISATEUR', 'garage'),
        'mot_de_passe' => env('ACCES_PRIVE_MOT_DE_PASSE'),
    ],
];
