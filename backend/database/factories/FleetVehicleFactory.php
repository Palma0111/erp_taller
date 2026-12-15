<?php

namespace Database\Factories;

use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\FleetVehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Vehículo de la flota ya sincronizado. Las pruebas de la sincronización usan
 * el proveedor simulado; esta fábrica es para las demás.
 *
 * @extends Factory<FleetVehicle>
 */
class FleetVehicleFactory extends Factory
{
    protected $model = FleetVehicle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'external_id' => fake()->unique()->numerify('FL-####'),
            'plate' => fake()->unique()->numerify('P######'),
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'year' => fake()->numberBetween(2015, 2025),
            'fuel_type' => FuelType::Diesel,
            'provider_tank_capacity' => '21.100',
            'odometer' => fake()->numberBetween(1000, 200000),
            'driver_external_id' => null,
            'driver_id' => null,
            'local_tank_capacity' => null,
            'expected_km_per_gallon' => null,
            'vehicle_id' => null,
            'content_hash' => hash('sha256', fake()->uuid()),
            'synced_at' => now(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function fuel(FuelType $type): static
    {
        return $this->state(fn (array $attributes) => ['fuel_type' => $type]);
    }
}
