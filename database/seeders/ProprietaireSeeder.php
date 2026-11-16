<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Crée (ou met à jour) le compte du propriétaire à partir du .env :
 * OWNER_NAME, OWNER_EMAIL, OWNER_PASSWORD. Aucun mot de passe n'est écrit dans le code.
 */
class ProprietaireSeeder extends Seeder
{
    public function run(): void
    {
        $courriel = env('OWNER_EMAIL');
        $motDePasse = env('OWNER_PASSWORD');

        if (! $courriel || ! $motDePasse || strlen($motDePasse) < 12) {
            throw new RuntimeException('OWNER_EMAIL et OWNER_PASSWORD (12 caractères au moins) doivent être définis dans .env.');
        }

        $proprietaire = User::updateOrCreate(
            ['email' => strtolower($courriel)],
            [
                'name' => env('OWNER_NAME', 'Propriétaire'),
                'password' => $motDePasse,
                'role' => Role::Proprietaire,
                'is_active' => true,
            ],
        );

        // Il a choisi son mot de passe (.env) : il a « rejoint », il n'attend pas d'invitation.
        if (! $proprietaire->joined_at) {
            $proprietaire->forceFill(['joined_at' => now()])->save();
        }

        $this->command?->info("Propriétaire prêt : {$courriel} (mot de passe : voir OWNER_PASSWORD dans .env).");
    }
}
