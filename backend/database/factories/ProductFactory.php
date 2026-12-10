<?php

namespace Database\Factories;

use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Productos sin existencia: el stock solo cambia con movimientos, y los
 * registra el servicio de inventario.
 *
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /** Repuestos comunes con su unidad, para que los datos de prueba sean verosímiles. */
    private const CATALOG = [
        ['Pastillas de freno delanteras', 'juego'],
        ['Aceite sintético 5W-30', 'litro'],
        ['Filtro de aceite', 'pieza'],
        ['Filtro de aire', 'pieza'],
        ['Bujía de iridio', 'pieza'],
        ['Líquido de frenos DOT 4', 'litro'],
        ['Banda de distribución', 'pieza'],
        ['Refrigerante', 'galón'],
    ];

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        [$name, $unit] = fake()->randomElement(self::CATALOG);
        $cost = fake()->randomFloat(2, 2, 90);

        return [
            'code' => fake()->unique()->bothify('REP-####??'),
            'name' => $name,
            'description' => null,
            'unit' => $unit,
            'cost' => number_format($cost, 2, '.', ''),
            // Entre 30 % y 60 % sobre el costo.
            'price' => number_format($cost * fake()->randomFloat(2, 1.3, 1.6), 2, '.', ''),
            'min_stock' => fake()->numberBetween(0, 5),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
