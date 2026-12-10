<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Services\WorkOrderService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dos salidas simultáneas del mismo producto no pueden partir de la misma
 * existencia: la segunda espera a que la primera termine.
 *
 * Usa una segunda conexión a la base, que solo ve datos confirmados. Por eso
 * no usa RefreshDatabase (todo quedaría dentro de una transacción sin
 * confirmar): confirma los datos y vacía las tablas antes y después.
 */
class StockConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** Código de MySQL/MariaDB: se agotó la espera de un bloqueo. */
    private const LOCK_WAIT_TIMEOUT = 1205;

    private const SECOND_CONNECTION = 'concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.'.self::SECOND_CONNECTION => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::purge(self::SECOND_CONNECTION);
        DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        // Lo confirmado no lo revierte nadie: se vacía para el resto de la suite.
        $this->truncateDatabaseTables();

        parent::tearDown();
    }

    public function test_a_stock_change_waits_while_another_transaction_holds_the_product(): void
    {
        $userId = User::factory()->create()->id;
        $product = Product::factory()->create();
        $this->app->make(StockService::class)->registerEntry($product->id, '5', '5.00', null, $userId);
        $order = WorkOrder::factory()->create();
        $orders = $this->app->make(WorkOrderService::class);

        // Otra petición bloquea el producto y todavía no termina.
        $other = DB::connection(self::SECOND_CONNECTION);
        $other->beginTransaction();
        $other->table('products')->where('id', $product->id)->lockForUpdate()->first();

        // Esta espera como mucho 1 segundo en lugar de los 50 por defecto.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $orders->addItem($order->id, $this->partData($product->id, '5'), $userId);
            $this->fail('Se esperaba que la salida esperara el bloqueo del producto.');
        } catch (QueryException $e) {
            $this->assertSame(self::LOCK_WAIT_TIMEOUT, $e->errorInfo[1]);
        } finally {
            $other->rollBack();
        }

        $this->assertSame('5.00', $product->fresh()->stock);
        $this->assertSame(0, $order->items()->count());
        $this->assertSame(1, $product->movements()->count());

        // Liberado el bloqueo, la salida pasa y la siguiente ya no encuentra existencia.
        $orders->addItem($order->id, $this->partData($product->id, '5'), $userId);
        $this->assertSame('0.00', $product->fresh()->stock);

        $this->expectException(InsufficientStockException::class);
        $orders->addItem($order->id, $this->partData($product->id, '1'), $userId);
    }

    /**
     * @return array<string, mixed>
     */
    private function partData(int $productId, string $quantity): array
    {
        return [
            'type' => WorkOrderItemType::Part,
            'product_id' => $productId,
            'description' => 'Filtro de aceite',
            'quantity' => $quantity,
            'unit_price' => '8.50',
        ];
    }
}
