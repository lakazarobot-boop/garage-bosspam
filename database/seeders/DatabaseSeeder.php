<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProprietaireSeeder::class);

        // Comptes et données fictifs : sur le poste seulement. Sur un serveur (test.afskills.com comme le domaine du
        // client), seul le propriétaire est créé ; le reste se fait par l'application.
        if (app()->environment('local')) {
            $this->call([EmployeDemoSeeder::class, ClientsDemoSeeder::class, ReservationsDemoSeeder::class]);
        }
    }
}
