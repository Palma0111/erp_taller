<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use Illuminate\Database\Seeder;

/**
 * Catálogo de demostración con su existencia inicial. La existencia no se
 * escribe directamente: entra como un movimiento de entrada, igual que en el
 * uso real, así que cuadra con su historial.
 *
 * Las entradas se atribuyen al primer usuario existente; el seeder no crea
 * usuarios. Hay productos en el mínimo y uno sin existencia, para probar los
 * avisos.
 */
class ProductSeeder extends Seeder
{
    /** [código, nombre, unidad, costo, precio, mínimo, existencia inicial] */
    private const CATALOG = [
        ['PF-1001', 'Pastillas de freno delanteras', 'juego', '18.50', '32.00', '2', '6'],
        ['PF-1002', 'Pastillas de freno traseras', 'juego', '16.00', '28.00', '2', '4'],
        ['AC-5W30', 'Aceite sintético 5W-30', 'litro', '6.25', '9.50', '10', '40'],
        ['AC-15W40', 'Aceite mineral 15W-40', 'litro', '4.10', '6.50', '10', '24'],
        ['FA-2001', 'Filtro de aceite', 'pieza', '3.80', '7.00', '5', '15'],
        ['FAI-3001', 'Filtro de aire', 'pieza', '7.40', '13.00', '3', '3'],
        ['BJ-IR01', 'Bujía de iridio', 'pieza', '6.90', '12.50', '8', '16'],
        ['LF-DOT4', 'Líquido de frenos DOT 4', 'litro', '5.60', '9.00', '2', '5'],
        ['RF-G01', 'Refrigerante', 'galón', '9.30', '15.00', '2', '1'],
        ['BD-4001', 'Banda de distribución', 'pieza', '24.00', '42.00', '1', '0'],
    ];

    public function run(StockService $stock): void
    {
        $user = User::query()->orderBy('id')->first();
        if ($user === null) {
            $this->command?->warn('ProductSeeder: no hay usuarios. Crea uno con `php artisan users:create` y vuelve a ejecutarlo.');

            return;
        }

        if (Product::query()->exists()) {
            $this->command?->warn('ProductSeeder: ya hay productos; no se agregan más.');

            return;
        }

        foreach (self::CATALOG as [$code, $name, $unit, $cost, $price, $minStock, $initialStock]) {
            $product = Product::query()->create([
                'code' => $code,
                'name' => $name,
                'unit' => $unit,
                'cost' => $cost,
                'price' => $price,
                'min_stock' => $minStock,
            ]);

            if ($initialStock !== '0') {
                $stock->registerEntry($product->id, $initialStock, $cost, 'Existencia inicial', $user->id);
            }
        }
    }
}
