<?php

namespace App\Enums;

/**
 * Droits qu'un propriétaire peut cocher pour un employé (D12, cahier M11, modélisation § 5).
 * Chaque cas est aussi une capacité `Gate` du même nom (voir AppServiceProvider).
 * La gestion des employés et le journal d'activité restent au propriétaire seul.
 */
enum Permission: string
{
    case Clients = 'clients';
    case RendezVous = 'rendez_vous';
    case Calendrier = 'calendrier';
    case Services = 'services';
    case Parametres = 'parametres';

    public function libelle(): string
    {
        return match ($this) {
            self::Clients => 'Clients',
            self::RendezVous => 'Demandes et rendez-vous',
            self::Calendrier => 'Calendrier',
            self::Services => 'Services et prix',
            self::Parametres => 'Paramètres',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Clients => 'Créer et modifier les clients, envoyer les codes d\'activation.',
            self::RendezVous => 'Traiter les demandes, accepter, refuser, modifier et terminer les rendez-vous.',
            self::Calendrier => 'Voir le calendrier, déplacer les rendez-vous, bloquer des périodes.',
            self::Services => 'Services, prix, durées et mode de confirmation.',
            self::Parametres => 'Heures d\'ouverture, taxes, frais de déplacement, textes des courriels.',
        };
    }
}
