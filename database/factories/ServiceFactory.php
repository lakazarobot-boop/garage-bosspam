<?php

namespace Database\Factories;

use App\Enums\ModeConfirmation;
use App\Enums\TypePrix;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Service '.fake()->unique()->numerify('####'),
            'description' => null,
            'duration_minutes' => 60,
            'buffer_minutes' => 30,
            'price_type' => TypePrix::Fixe,
            'price_cents' => 8000,
            'show_price' => true,
            'approval_mode' => ModeConfirmation::Automatique,
        ];
    }
}
