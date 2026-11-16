<?php

namespace Database\Factories;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => Role::Employe,
            'is_active' => true,
            'receives_emails' => true,
            'joined_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    public function proprietaire(): static
    {
        return $this->state(fn () => ['role' => Role::Proprietaire]);
    }

    /** Invité par le propriétaire, n'a pas encore choisi son mot de passe. */
    public function invite(): static
    {
        return $this->state(fn () => ['invited_at' => now(), 'joined_at' => null]);
    }

    public function inactif(): static
    {
        return $this->state(fn () => ['is_active' => false, 'deactivated_at' => now()]);
    }

    /** @param  list<Permission>  $permissions */
    public function avecDroits(array $permissions): static
    {
        return $this->afterCreating(fn (User $user) => $user->accorderDroits($permissions));
    }
}
