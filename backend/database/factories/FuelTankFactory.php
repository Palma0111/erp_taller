<?php

namespace Database\Factories;

use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\FuelTank;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tanque vacío y activo. La existencia se carga con entradas de
 * FuelStockService, para que coincida con su historial.
 *
 * @extends Factory<FuelTank>
 */
class FuelTankFactory extends Factory
{
    protected $model = FuelTank::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Tanque '.fake()->unique()->numerify('###'),
            'fuel_type' => FuelType::Diesel,
            'capacity' => '2000.000',
            'min_stock' => '200.000',
            'is_active' => true,
        ];
    }

    public function fuel(FuelType $fuelType): static
    {
        return $this->state(fn (): array => ['fuel_type' => $fuelType]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
