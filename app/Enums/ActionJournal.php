<?php

namespace App\Enums;

/**
 * Ce que retient le journal d'activité (cahier M11). Chaque action a une phrase au passé,
 * précédée de l'auteur : « Marie Gagnon a créé le client ».
 */
enum ActionJournal: string
{
    case ClientCree = 'client.cree';
    case ClientModifie = 'client.modifie';
    case ClientCodeRegenere = 'client.code_regenere';
    case ClientAccesEnvoye = 'client.acces_envoye';
    case ClientDesactive = 'client.desactive';
    case ClientReactive = 'client.reactive';
    case ClientActive = 'client.active';
    case ClientMotDePasseReinitialise = 'client.mot_de_passe_reinitialise';
    case ClientCourrielModifie = 'client.courriel_modifie';
    case ClientMotDePasseChange = 'client.mot_de_passe_change';
    case ClientDonneesExportees = 'client.donnees_exportees';
    case ClientSuppressionDemandee = 'client.suppression_demandee';
    case ClientSuppressionAnnulee = 'client.suppression_annulee';
    case ClientDetruit = 'client.detruit';
    case ClientDossierGarde = 'client.dossier_garde';

    case EmployeInvite = 'employe.invite';
    case EmployeInvitationRenvoyee = 'employe.invitation_renvoyee';
    case EmployeModifie = 'employe.modifie';
    case EmployeDesactive = 'employe.desactive';
    case EmployeReactive = 'employe.reactive';
    case EmployeARejoint = 'employe.a_rejoint';
    case PersonnelMotDePasseReinitialise = 'personnel.mot_de_passe_reinitialise';

    case DemandeConvertie = 'demande.convertie';
    case DemandeRefusee = 'demande.refusee';
    case DemandeArchivee = 'demande.archivee';

    case ServiceCree = 'service.cree';
    case ServiceModifie = 'service.modifie';
    case ServiceDesactive = 'service.desactive';
    case ServiceReactive = 'service.reactive';

    case ParametresModifies = 'parametres.modifies';
    case HeuresModifiees = 'parametres.heures_modifiees';
    case FermetureAjoutee = 'parametres.fermeture_ajoutee';
    case FermetureSupprimee = 'parametres.fermeture_supprimee';

    /** Phrase au passé, sans l'auteur ni le sujet. */
    public function libelle(): string
    {
        return match ($this) {
            self::ClientCree => 'a créé la fiche du client',
            self::ClientModifie => 'a modifié la fiche du client',
            self::ClientCodeRegenere => 'a régénéré le code d\'activation du client',
            self::ClientAccesEnvoye => 'a envoyé par courriel le code d\'activation du client',
            self::ClientDesactive => 'a désactivé le compte du client',
            self::ClientReactive => 'a réactivé le compte du client',
            self::ClientActive => 'a activé son compte avec son code',
            self::ClientMotDePasseReinitialise => 'a changé son mot de passe par le lien « mot de passe oublié »',
            self::EmployeInvite => 'a invité l\'employé',
            self::EmployeInvitationRenvoyee => 'a renvoyé l\'invitation de l\'employé',
            self::EmployeModifie => 'a modifié le compte de l\'employé',
            self::EmployeDesactive => 'a désactivé l\'accès de l\'employé',
            self::EmployeReactive => 'a réactivé l\'accès de l\'employé',
            self::EmployeARejoint => 'a accepté son invitation et choisi son mot de passe',
            self::PersonnelMotDePasseReinitialise => 'a changé son mot de passe par le lien « mot de passe oublié »',
            self::ClientCourrielModifie => 'a changé son courriel dans son espace (l\'ancienne adresse a été avertie)',
            self::ClientMotDePasseChange => 'a changé son mot de passe dans son espace',
            self::ClientDonneesExportees => 'a exporté les données du client (Loi 25)',
            self::ClientSuppressionDemandee => 'a demandé la suppression de son compte (Loi 25)',
            self::ClientSuppressionAnnulee => 'a annulé sa demande de suppression de compte',
            self::ClientDetruit => 'a supprimé définitivement le client et ses données (Loi 25)',
            self::ClientDossierGarde => 'a gardé le dossier du client, avisé de sa suppression (le client a répondu)',
            self::DemandeConvertie => 'a converti en client la demande',
            self::DemandeRefusee => 'a refusé la demande',
            self::DemandeArchivee => 'a archivé la demande',
            self::ServiceCree => 'a créé le service',
            self::ServiceModifie => 'a modifié le service',
            self::ServiceDesactive => 'a désactivé le service',
            self::ServiceReactive => 'a réactivé le service',
            self::ParametresModifies => 'a modifié les paramètres',
            self::HeuresModifiees => 'a modifié les heures d\'ouverture',
            self::FermetureAjoutee => 'a bloqué une période',
            self::FermetureSupprimee => 'a supprimé une période bloquée',
        };
    }

    /** L'action est faite par la personne même qu'elle concerne (le sujet n'est pas répété). */
    public function surSoiMeme(): bool
    {
        return in_array($this, [
            self::ClientActive, self::ClientMotDePasseReinitialise, self::ClientCourrielModifie, self::ClientMotDePasseChange,
            self::ClientSuppressionDemandee, self::ClientSuppressionAnnulee,
            self::EmployeARejoint, self::PersonnelMotDePasseReinitialise,
        ], true);
    }

    /** Catégorie du filtre du journal (JournalController::CATEGORIES). */
    public function categorie(): string
    {
        return match (explode('.', $this->value)[0]) {
            'client' => 'clients',
            'service' => 'services',
            'demande' => 'demandes',
            'parametres' => 'parametres',
            default => 'equipe',
        };
    }

    /** @return list<self> */
    public static function deLaCategorie(string $categorie): array
    {
        return array_values(array_filter(self::cases(), fn (self $action) => $action->categorie() === $categorie));
    }

    public function icone(): string
    {
        return match ($this) {
            self::ClientCree, self::EmployeInvite => 'user-plus',
            self::ClientCodeRegenere, self::ClientActive => 'key-round',
            self::ClientAccesEnvoye, self::EmployeInvitationRenvoyee => 'mail',
            self::ClientDesactive, self::EmployeDesactive => 'user-x',
            self::ClientReactive, self::EmployeReactive, self::EmployeARejoint => 'user-check',
            self::ClientMotDePasseReinitialise, self::PersonnelMotDePasseReinitialise => 'lock',
            self::ServiceCree, self::ServiceModifie, self::ServiceReactive => 'wrench',
            self::ClientCourrielModifie => 'mail',
            self::ClientMotDePasseChange => 'lock',
            self::ClientDonneesExportees => 'arrow-down',
            self::ClientSuppressionDemandee, self::ClientSuppressionAnnulee, self::ClientDetruit => 'trash-2',
            self::DemandeConvertie => 'user-check',
            self::DemandeRefusee => 'x',
            self::DemandeArchivee => 'check',
            self::ServiceDesactive => 'circle-pause',
            self::ParametresModifies => 'settings',
            self::HeuresModifiees => 'clock',
            self::FermetureAjoutee, self::FermetureSupprimee => 'calendar-x',
            default => 'pencil',
        };
    }
}
