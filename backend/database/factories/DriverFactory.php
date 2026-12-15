<?php

namespace Database\Factories;

use App\Modules\Fuel\Models\Driver;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Conductor ya sincronizado. Las pruebas de la sincronización usan el
 * proveedor simulado; esta fábrica es para las demás.
 *
 * @extends Factory<Driver>
 */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'external_id' => fake()->unique()->numerify('CD-####'),
            'name' => fake()->name(),
            'license_number' => fake()->numerify('LIC-####-######'),
            'content_hash' => hash('sha256', fake()->uuid()),
            'synced_at' => now(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }
}
