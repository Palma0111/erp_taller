<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            // Administrador por defecto: puede hacer todo, como antes de los roles.
            'role' => Role::Admin,
            'is_active' => true,
        ];
    }

    public function role(Role $role): static
    {
        return $this->state(fn (array $attributes) => ['role' => $role]);
    }

    public function reception(): static
    {
        return $this->role(Role::Reception);
    }

    public function mechanic(): static
    {
        return $this->role(Role::Mechanic);
    }

    public function inventoryManager(): static
    {
        return $this->role(Role::InventoryManager);
    }

    public function fuelDispatcher(): static
    {
        return $this->role(Role::FuelDispatcher);
    }

    public function root(): static
    {
        return $this->state(fn (array $attributes) => ['role' => Role::Admin, 'is_root' => true]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
