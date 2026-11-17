<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'make' => fake()->randomElement(['Toyota', 'Honda', 'Hyundai', 'Mazda', 'Ford']),
            'model' => fake()->randomElement(['Corolla', 'Civic', 'Elantra', 'CX-5', 'Escape']),
            'year' => fake()->numberBetween(2010, 2025),
            'mileage' => fake()->numberBetween(20_000, 180_000),
        ];
    }
}
