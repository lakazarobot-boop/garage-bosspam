<?php

namespace Database\Factories;

use App\Enums\StatutClient;
use App\Models\Client;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Données FICTIVES seulement (jamais de vraie personne, Loi 25).
 *
 * @extends Factory<Client>
 */
class ClientFactory extends Factory
{
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '514-555-'.fake()->numerify('####'),
            'address_line' => fake()->buildingNumber().', rue '.fake()->lastName(),
            'city' => 'Montréal',
            'postal_code' => fake()->randomElement(['H2J 1A1', 'H1X 2B3', 'H3T 1C5', 'H4A 3K8', 'H8N 2E4']),
            'contact_preference' => 'courriel',
            'status' => StatutClient::Invite,
            'source' => 'garage',
        ];
    }

    public function actif(): static
    {
        return $this->state(fn () => [
            'status' => StatutClient::Actif,
            'activated_at' => now(),
            'privacy_consent_at' => now(),
        ])->afterMaking(function (Client $client) {
            $client->password ??= Hash::make('password'); // un mot de passe passé à create() est gardé
        });
    }
}
