<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProprietaireSeeder::class);

        // Jamais en production : comptes et données fictifs pour le local et la démo.
        if (app()->environment(['local', 'demo'])) {
            $this->call([EmployeDemoSeeder::class, ClientsDemoSeeder::class, ReservationsDemoSeeder::class]);
        }
    }
}
