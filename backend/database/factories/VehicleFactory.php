<?php

namespace Database\Factories;

use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    /** Modelos comunes por marca, para que los datos de prueba sean verosímiles. */
    private const MODELS_BY_BRAND = [
        'Toyota' => ['Corolla', 'Hilux', 'Yaris', 'RAV4'],
        'Nissan' => ['Sentra', 'Frontier', 'Versa', 'X-Trail'],
        'Hyundai' => ['Accent', 'Elantra', 'Tucson'],
        'Kia' => ['Rio', 'Sportage', 'Picanto'],
        'Mazda' => ['3', 'CX-5', 'BT-50'],
        'Honda' => ['Civic', 'CR-V', 'Fit'],
        'Mitsubishi' => ['L200', 'Montero', 'Lancer'],
    ];

    private const COLORS = ['Blanco', 'Negro', 'Gris', 'Plata', 'Rojo', 'Azul', 'Verde'];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $brand = fake()->randomKey(self::MODELS_BY_BRAND);

        return [
            'client_id' => Client::factory(),
            // Ya normalizada: mayúsculas, sin espacios ni guiones.
            'plate' => fake()->unique()->numerify('P######'),
            'brand' => $brand,
            'model' => fake()->randomElement(self::MODELS_BY_BRAND[$brand]),
            'color' => fake()->randomElement(self::COLORS),
            'year' => fake()->numberBetween(2000, (int) date('Y')),
            'mileage' => fake()->numberBetween(0, 300_000),
            // 17 caracteres con el alfabeto de un VIN (sin I, O ni Q).
            'vin' => fake()->optional(0.6)->regexify('[A-HJ-NPR-Z0-9]{17}'),
        ];
    }
}
