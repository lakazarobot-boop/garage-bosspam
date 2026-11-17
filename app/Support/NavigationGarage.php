<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Menu du tableau de bord du garage (modélisation § 8). Un élément n'apparaît que si
 * l'utilisateur a la capacité correspondante ; la route le vérifie aussi côté serveur.
 */
final class NavigationGarage
{
    /** @return list<array{route: string, libelle: string, icone: string, capacite: ?string}> */
    public static function elements(): array
    {
        return [
            ['route' => 'garage.tableau-de-bord', 'libelle' => 'Accueil', 'icone' => 'layout-dashboard', 'capacite' => null],
            ['route' => 'garage.avis', 'libelle' => 'Avis', 'icone' => 'bell', 'capacite' => null],
            ['route' => 'garage.a-traiter', 'libelle' => 'À traiter', 'icone' => 'inbox', 'capacite' => 'rendez_vous'],
            ['route' => 'garage.demandes', 'libelle' => 'Demandes', 'icone' => 'message-square', 'capacite' => 'rendez_vous'],
            ['route' => 'garage.calendrier', 'libelle' => 'Calendrier', 'icone' => 'calendar-days', 'capacite' => 'calendrier'],
            ['route' => 'garage.rendez-vous', 'libelle' => 'Rendez-vous', 'icone' => 'calendar-check', 'capacite' => 'rendez_vous'],
            ['route' => 'garage.clients', 'libelle' => 'Clients', 'icone' => 'users', 'capacite' => 'clients'],
            ['route' => 'garage.services', 'libelle' => 'Services', 'icone' => 'wrench', 'capacite' => 'services'],
            ['route' => 'garage.parametres', 'libelle' => 'Paramètres', 'icone' => 'settings', 'capacite' => 'parametres'],
            ['route' => 'garage.employes', 'libelle' => 'Employés', 'icone' => 'user-cog', 'capacite' => 'employes'],
            ['route' => 'garage.journal', 'libelle' => 'Journal', 'icone' => 'scroll-text', 'capacite' => 'journal'],
        ];
    }

    /** @return list<array{route: string, libelle: string, icone: string, capacite: ?string}> */
    public static function pour(User $utilisateur): array
    {
        return array_values(array_filter(
            self::elements(),
            fn (array $element) => $element['capacite'] === null
                || Gate::forUser($utilisateur)->allows($element['capacite']),
        ));
    }
}
