<?php

namespace Database\Seeders;

use App\Enums\StatutDemande;
use App\Models\Client;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Support\CalculCreneaux;
use App\Support\TransitionRendezVous;
use Illuminate\Database\Seeder;

/**
 * LOCAL ET DÉMO SEULEMENT : véhicules et rendez-vous du client de démonstration, deux demandes de visiteurs.
 * Données fictives (adresses @exemple.test, numéros 555-01xx). Rejouable : n'ajoute que ce qui manque.
 */
class ReservationsDemoSeeder extends Seeder
{
    public function run(): void
    {
        $client = Client::query()->where('email', 'client.demo@garagebosspam.test')->first();

        if ($client && $client->vehicles()->doesntExist()) {
            $client->vehicles()->create([
                'make' => 'Toyota', 'model' => 'RAV4', 'year' => 2019, 'plate' => 'FKD 482', 'mileage' => 96_400,
                'oil_last_change_date' => now()->subMonths(5)->toDateString(), 'oil_last_change_km' => 89_100,
                'oil_interval_km' => 8000, 'oil_interval_months' => 6, 'tire_size' => '225/65R17', 'tire_season' => 'hiver', 'tires_on_rims' => true,
                'notes' => 'Léger bruit à l\'avant droit au démarrage, par temps froid.',
            ]);
            $client->vehicles()->create(['make' => 'Honda', 'model' => 'Civic', 'year' => 2015, 'mileage' => 163_000]);
        }

        if ($client && $client->appointments()->doesntExist()) {
            $service = Service::query()->where('slug', 'changement-d-huile')->first();
            $libre = collect(CalculCreneaux::pourService($service))->flatten()->first(fn ($c) => $c->gte(now()->addDays(4)) && $c->hour === 10);

            if ($libre) {
                TransitionRendezVous::reserver($client, $service, $client->vehicles()->first(),
                    ['address_line' => $client->address_line ?? '1200, rue Beaubien Est', 'city' => $client->city ?? 'Montréal', 'postal_code' => $client->postal_code ?? 'H2S 1T1'],
                    $libre, 'Stationnement dans l\'entrée, côté gauche.');
            }
        }

        if (ServiceRequest::query()->doesntExist()) {
            foreach ([
                ['Marc', 'Tremblay', 'marc.tremblay@exemple.test', '438-555-0142', 'Laval', 'H7N 1A1', 'Mazda', 'CX-5', 2019, 'changement-de-freins', 'cette_semaine', 'Ça grince au freinage depuis une semaine.'],
                ['Sophie', 'Côté', 'sophie.cote@exemple.test', '514-555-0158', 'Montréal', 'H1V 2C3', 'Hyundai', 'Elantra', 2017, null, 'des_que_possible', 'Le voyant moteur s\'est allumé ce matin.'],
            ] as [$prenom, $nom, $courriel, $tel, $ville, $cp, $marque, $modele, $annee, $service, $periode, $message]) {
                (new ServiceRequest)->forceFill([
                    'first_name' => $prenom, 'last_name' => $nom, 'email' => $courriel, 'phone' => $tel, 'city' => $ville, 'postal_code' => $cp,
                    'vehicle_make' => $marque, 'vehicle_model' => $modele, 'vehicle_year' => $annee,
                    'service_id' => $service ? Service::query()->where('slug', $service)->value('id') : null,
                    'preferred_period' => $periode, 'message' => $message, 'consent_at' => now(),
                    'privacy_policy_version' => config('garage.politique_version'), 'status' => StatutDemande::Nouvelle, 'last_exchange_at' => now(),
                ])->save();
            }
        }
    }
}
