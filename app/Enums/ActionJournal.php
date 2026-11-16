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

    case EmployeInvite = 'employe.invite';
    case EmployeInvitationRenvoyee = 'employe.invitation_renvoyee';
    case EmployeModifie = 'employe.modifie';
    case EmployeDesactive = 'employe.desactive';
    case EmployeReactive = 'employe.reactive';
    case EmployeARejoint = 'employe.a_rejoint';
    case PersonnelMotDePasseReinitialise = 'personnel.mot_de_passe_reinitialise';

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
        };
    }

    /** L'action est faite par la personne même qu'elle concerne (le sujet n'est pas répété). */
    public function surSoiMeme(): bool
    {
        return in_array($this, [
            self::ClientActive, self::ClientMotDePasseReinitialise,
            self::EmployeARejoint, self::PersonnelMotDePasseReinitialise,
        ], true);
    }

    public function categorie(): string
    {
        return explode('.', $this->value)[0] === 'client' ? 'clients' : 'equipe';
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
            default => 'pencil',
        };
    }
}
