<?php

namespace Database\Factories;

use App\Enums\StatutRendezVous;
use App\Enums\TypePrix;
use App\Enums\ZoneDeplacement;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    public function definition(): array
    {
        $debut = now()->addDays(5)->setTime(10, 0);

        return [
            'client_id' => Client::factory(),
            'service_id' => Service::factory(),
            'status' => StatutRendezVous::Confirme,
            'starts_at' => $debut,
            'ends_at' => $debut->copy()->addHour(),
            'buffer_minutes' => 30,
            'address_line' => '1200, rue Beaubien Est',
            'city' => 'Montréal',
            'postal_code' => 'H2S 1T1',
            'travel_zone' => ZoneDeplacement::Ile,
            'travel_fee_cents' => 0,
            'price_type' => TypePrix::Fixe,
            'price_cents' => 8000,
            'price_shown' => true,
            'source' => 'client',
        ];
    }

    /** De $debut (« 2026-11-18 10:00 ») pour $minutes, avec $route minutes de route ensuite. */
    public function a(string $debut, int $minutes = 60, int $route = 30): static
    {
        return $this->state(fn () => [
            'starts_at' => $debut,
            'ends_at' => Carbon::parse($debut)->addMinutes($minutes),
            'buffer_minutes' => $route,
        ]);
    }
}
