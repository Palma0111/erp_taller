<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Movimientos sueltos para probar el esquema y los modelos. No actualizan la
 * existencia del producto: para eso está el servicio de inventario, que es lo
 * que deben usar las pruebas de reglas.
 *
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    protected $model = StockMovement::class;

    /**
     * Una entrada de piezas con su costo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 20);

        return [
            'product_id' => Product::factory(),
            'type' => StockMovementType::Entry,
            'quantity' => $quantity,
            'stock_after' => $quantity,
            'unit_cost' => fake()->randomFloat(2, 2, 90),
            'work_order_id' => null,
            'work_order_item_id' => null,
            'created_by' => User::factory(),
            'reason' => null,
        ];
    }
}
