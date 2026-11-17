<?php

/*
 * Durées de conservation (cahier § 7.1, décision D27 ; modélisation § 2.5) — UNE seule source, citée par la
 * politique de confidentialité. Changer une durée = nouvelle version de la politique.
 */
return [
    // Compte client, véhicules, rendez-vous, photos de véhicule : 36 mois sans aucune activité (prescription de 3 ans,
    // art. 2925 C.c.Q.), avec un avis par courriel 30 jours avant.
    'compte_inactif_mois' => 36,
    'avis_jours_avant' => 30,

    // Suppression demandée par le client (Loi 25) : au plus 30 jours après la demande.
    'suppression_demandee_jours' => 30,

    // Demande de visiteur non convertie (refusée, archivée, sans suite) : 24 mois après le dernier échange.
    'demande_mois' => 24,

    // Photos jointes à un rendez-vous : 12 mois après le rendez-vous.
    'photos_rendez_vous_mois' => 12,

    // Véhicule ou photo supprimé par le client : 30 jours en corbeille.
    'corbeille_jours' => 30,

    // Compte d'un employé parti : détruit 12 mois après sa désactivation.
    'employe_parti_mois' => 12,

    // Journal d'activité du personnel, avis de la cloche et journaux du serveur : 12 mois.
    'journal_mois' => 12,

    // Dossier des journaux du serveur purgés après `journal_mois` (revue Pat, étape 6, D16). Les tests le pointent
    // ailleurs (phpunit.xml) : une horloge simulée dans trois ans effacerait sinon les vrais journaux du poste.
    'dossier_journaux' => env('CONSERVATION_DOSSIER_JOURNAUX', storage_path('logs')),
];
