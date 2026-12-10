<?php

namespace Tests\Feature\Database;

use App\Models\User;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Verifica las restricciones de products, stock_movements y el producto de
 * work_order_items directamente contra la base de datos. Las filas padre de
 * otros módulos (usuarios, órdenes) salen de sus factories; lo que se prueba
 * se escribe con consultas directas, sin modelos ni validaciones.
 */
class InventorySchemaTest extends TestCase
{
    use RefreshDatabase;

    /** Código de MySQL/MariaDB: la fila hija apunta a un padre inexistente. */
    private const FK_PARENT_MISSING = 1452;

    /** Código de MySQL/MariaDB: el padre no se puede borrar porque tiene hijos. */
    private const FK_ROW_IS_REFERENCED = 1451;

    public function test_duplicate_code_violates_unique_constraint(): void
    {
        $this->insertProduct(['code' => 'FIL-123']);

        $this->expectException(UniqueConstraintViolationException::class);

        $this->insertProduct(['code' => 'FIL-123']);
    }

    public function test_new_product_starts_without_stock_active_and_with_zero_cost(): void
    {
        $id = $this->insertProduct();

        $product = DB::table('products')->find($id);

        $this->assertSame('0.00', (string) $product->stock);
        $this->assertSame('0.00', (string) $product->min_stock);
        $this->assertSame('0.00', (string) $product->cost);
        $this->assertSame(1, (int) $product->is_active);
        $this->assertNull($product->description);
    }

    public function test_product_with_movements_cannot_be_deleted(): void
    {
        $productId = $this->insertProduct();
        $this->insertMovement($productId);

        $this->assertParentIsProtected('products', $productId);
    }

    public function test_product_used_in_a_work_order_cannot_be_deleted(): void
    {
        $productId = $this->insertProduct();
        $this->insertItem(WorkOrder::factory()->create()->id, $productId);

        $this->assertParentIsProtected('products', $productId);
    }

    public function test_user_with_movements_cannot_be_deleted(): void
    {
        $userId = User::factory()->create()->id;
        $this->insertMovement($this->insertProduct(), ['created_by' => $userId]);

        $this->assertParentIsProtected('users', $userId);
    }

    public function test_work_order_with_movements_cannot_be_deleted(): void
    {
        $orderId = WorkOrder::factory()->create()->id;
        $this->insertMovement($this->insertProduct(), ['work_order_id' => $orderId]);

        $this->assertParentIsProtected('work_orders', $orderId);
    }

    public function test_removing_the_line_keeps_the_movement_and_its_work_order(): void
    {
        $orderId = WorkOrder::factory()->create()->id;
        $productId = $this->insertProduct();
        $itemId = $this->insertItem($orderId, $productId);
        $movementId = $this->insertMovement($productId, [
            'type' => 'work_order_out',
            'quantity' => '-2.00',
            'work_order_id' => $orderId,
            'work_order_item_id' => $itemId,
        ]);

        DB::table('work_order_items')->where('id', $itemId)->delete();

        $this->assertDatabaseHas('stock_movements', [
            'id' => $movementId,
            'work_order_id' => $orderId,
            'work_order_item_id' => null,
        ]);
    }

    public function test_movement_with_nonexistent_product_violates_foreign_key(): void
    {
        $exception = $this->catchQueryException(fn () => $this->insertMovement(999_999));

        $this->assertSame(self::FK_PARENT_MISSING, $exception->errorInfo[1]);
    }

    public function test_line_with_nonexistent_product_violates_foreign_key(): void
    {
        $orderId = WorkOrder::factory()->create()->id;

        $exception = $this->catchQueryException(fn () => $this->insertItem($orderId, 999_999));

        $this->assertSame(self::FK_PARENT_MISSING, $exception->errorInfo[1]);
    }

    public function test_line_without_product_is_allowed(): void
    {
        $itemId = $this->insertItem(WorkOrder::factory()->create()->id, null);

        $this->assertDatabaseHas('work_order_items', ['id' => $itemId, 'product_id' => null]);
    }

    public function test_movement_quantity_keeps_its_sign_and_two_decimals(): void
    {
        $movementId = $this->insertMovement($this->insertProduct(), [
            'type' => 'adjustment',
            'quantity' => '-1.25',
            'stock_after' => '99999999.99',
            'unit_cost' => null,
        ]);

        $movement = DB::table('stock_movements')->find($movementId);

        $this->assertSame('-1.25', (string) $movement->quantity);
        $this->assertSame('99999999.99', (string) $movement->stock_after);
        $this->assertNull($movement->unit_cost);
    }

    public function test_movements_have_no_updated_at(): void
    {
        $this->assertTrue(Schema::hasColumn('stock_movements', 'created_at'));
        $this->assertFalse(Schema::hasColumn('stock_movements', 'updated_at'));
    }

    public function test_tables_have_the_indexes_the_queries_need(): void
    {
        $movementIndexes = collect(Schema::getIndexes('stock_movements'))->pluck('columns');
        $itemIndexes = collect(Schema::getIndexes('work_order_items'))->pluck('columns');
        $productIndexes = collect(Schema::getIndexes('products'))->pluck('columns');

        $this->assertContains(['product_id'], $movementIndexes);
        $this->assertContains(['work_order_id'], $movementIndexes);
        $this->assertContains(['work_order_item_id'], $movementIndexes);
        $this->assertContains(['created_by'], $movementIndexes);
        $this->assertContains(['product_id'], $itemIndexes);
        $this->assertContains(['code'], $productIndexes);
    }

    private function assertParentIsProtected(string $table, int $id): void
    {
        $exception = $this->catchQueryException(
            fn () => DB::table($table)->where('id', $id)->delete(),
        );

        $this->assertSame(self::FK_ROW_IS_REFERENCED, $exception->errorInfo[1]);
        $this->assertDatabaseHas($table, ['id' => $id]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertProduct(array $overrides = []): int
    {
        return DB::table('products')->insertGetId([
            'code' => fake()->unique()->bothify('REP-####??'),
            'name' => 'Filtro de aceite',
            'unit' => 'pieza',
            'price' => '8.50',
            'created_at' => now(),
            'updated_at' => now(),
            ...$overrides,
        ]);
    }

    /**
     * Una entrada de 10 piezas, salvo lo que se reemplace.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function insertMovement(int $productId, array $overrides = []): int
    {
        return DB::table('stock_movements')->insertGetId([
            'product_id' => $productId,
            'type' => 'entry',
            'quantity' => '10.00',
            'stock_after' => '10.00',
            'unit_cost' => '5.00',
            'created_at' => now(),
            ...$overrides,
            'created_by' => $overrides['created_by'] ?? User::factory()->create()->id,
        ]);
    }

    private function insertItem(int $workOrderId, ?int $productId): int
    {
        return DB::table('work_order_items')->insertGetId([
            'work_order_id' => $workOrderId,
            'type' => 'part',
            'product_id' => $productId,
            'description' => 'Filtro de aceite',
            'quantity' => '1.00',
            'unit_price' => '8.50',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function catchQueryException(callable $callback): QueryException
    {
        try {
            $callback();
        } catch (QueryException $exception) {
            return $exception;
        }

        $this->fail('Se esperaba que la base de datos rechazara la operación.');
    }
}
