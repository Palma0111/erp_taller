<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * Modelos, enum y factories del inventario. Las reglas de existencia
 * (entradas, ajustes, salidas a órdenes) se prueban en su servicio.
 */
class InventoryModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_code_is_saved_normalized(): void
    {
        $product = Product::factory()->create(['code' => '  fil-123 ']);

        $this->assertSame('FIL-123', $product->code);
        $this->assertDatabaseHas('products', ['id' => $product->id, 'code' => 'FIL-123']);
    }

    public function test_amounts_keep_two_decimals_and_active_is_boolean(): void
    {
        $product = Product::factory()->create([
            'cost' => 12.5,
            'price' => '19.99',
            'min_stock' => 3,
        ])->fresh();

        $this->assertSame('12.50', $product->cost);
        $this->assertSame('19.99', $product->price);
        $this->assertSame('3.00', $product->min_stock);
        $this->assertSame('0.00', $product->stock);
        $this->assertTrue($product->is_active);
        $this->assertFalse(Product::factory()->inactive()->create()->fresh()->is_active);
    }

    public function test_stock_is_not_mass_assignable(): void
    {
        // Con create y no con la factory: las factories ignoran #[Fillable].
        $product = Product::create([
            'code' => 'FIL-123',
            'name' => 'Filtro de aceite',
            'unit' => 'pieza',
            'price' => '8.50',
            'stock' => 50,
        ])->fresh();

        $this->assertSame('0.00', $product->stock);
    }

    public function test_movement_casts_its_type_and_keeps_the_sign(): void
    {
        $movement = StockMovement::factory()->create([
            'type' => StockMovementType::WorkOrderOut,
            'quantity' => '-2.5',
            'stock_after' => '7.5',
            'unit_cost' => null,
        ])->fresh();

        $this->assertSame(StockMovementType::WorkOrderOut, $movement->type);
        $this->assertSame('-2.50', $movement->quantity);
        $this->assertSame('7.50', $movement->stock_after);
        $this->assertNull($movement->unit_cost);
        $this->assertNotNull($movement->created_at);
        $this->assertNull($movement->updated_at);
    }

    public function test_relations_link_products_movements_orders_and_lines(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $order = WorkOrder::factory()->create();
        $item = WorkOrderItem::factory()->part()->for($order)->create(['product_id' => $product->id]);
        $movement = StockMovement::factory()->for($product)->for($user, 'creator')->create([
            'type' => StockMovementType::WorkOrderOut,
            'quantity' => '-1',
            'work_order_id' => $order->id,
            'work_order_item_id' => $item->id,
        ]);

        $this->assertTrue($movement->product->is($product));
        $this->assertTrue($movement->creator->is($user));
        $this->assertTrue($movement->workOrder->is($order));
        $this->assertTrue($movement->workOrderItem->is($item));
        $this->assertTrue($item->product->is($product));
        $this->assertSame([$movement->id], $product->movements->pluck('id')->all());
        $this->assertSame([$item->id], $product->workOrderItems->pluck('id')->all());
    }

    public function test_labor_line_has_no_product(): void
    {
        $item = WorkOrderItem::factory()->labor()->create();

        $this->assertNull($item->product_id);
        $this->assertNull($item->product);
    }

    public function test_movement_cannot_be_edited(): void
    {
        $movement = StockMovement::factory()->create(['reason' => null]);

        try {
            $movement->update(['reason' => 'Corrección']);
            $this->fail('Se esperaba que el modelo rechazara la edición.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('no se edita', $exception->getMessage());
        }

        $this->assertDatabaseHas('stock_movements', ['id' => $movement->id, 'reason' => null]);
    }

    public function test_movement_cannot_be_deleted(): void
    {
        $movement = StockMovement::factory()->create();

        try {
            $movement->delete();
            $this->fail('Se esperaba que el modelo rechazara el borrado.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('no se borra', $exception->getMessage());
        }

        $this->assertDatabaseHas('stock_movements', ['id' => $movement->id]);
    }

    public function test_movement_types_have_spanish_labels(): void
    {
        $this->assertSame(
            ['Entrada', 'Ajuste', 'Salida a orden', 'Devolución de orden'],
            array_map(fn (StockMovementType $type): string => $type->label(), StockMovementType::cases()),
        );
    }
}
