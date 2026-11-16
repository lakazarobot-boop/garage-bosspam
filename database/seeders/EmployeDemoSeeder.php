<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * LOCAL ET DÉMO SEULEMENT : un employé fictif aux droits limités, pour voir le filtrage des droits
 * (Demandes et rendez-vous + Calendrier). Mot de passe : EMPLOYE_DEMO_PASSWORD dans .env.
 */
class EmployeDemoSeeder extends Seeder
{
    public function run(): void
    {
        $motDePasse = env('EMPLOYE_DEMO_PASSWORD');

        if (! $motDePasse) {
            $this->command?->warn('EMPLOYE_DEMO_PASSWORD absent du .env : employé de démonstration non créé.');

            return;
        }

        $employe = User::updateOrCreate(
            ['email' => 'employe@garagebosspam.test'],
            [
                'name' => 'Employé Démo',
                'password' => $motDePasse,
                'role' => Role::Employe,
                'is_active' => true,
            ],
        );

        if (! $employe->joined_at) {
            $employe->forceFill(['joined_at' => now()])->save();
        }

        $employe->droits()->delete();
        $employe->accorderDroits([Permission::RendezVous, Permission::Calendrier]);

        $this->command?->info('Employé de démonstration prêt : employe@garagebosspam.test (droits : rendez-vous, calendrier).');
    }
}
