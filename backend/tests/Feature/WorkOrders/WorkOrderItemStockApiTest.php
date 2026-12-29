<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Líneas de repuesto del catálogo por la API (Issue #42): product_id,
 * valores tomados del producto y los errores de existencia.
 */
class WorkOrderItemStockApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private WorkOrder $order;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsUser();
        $this->order = WorkOrder::factory()->create();
        $this->product = Product::factory()->create([
            'code' => 'PF-1001',
            'name' => 'Pastillas de freno delanteras',
            'unit' => 'juego',
            'price' => '35.50',
        ]);
        app(StockService::class)->registerEntry($this->product->id, '5', '20.00', null, $this->user->id);
    }

    // --- POST /api/work-orders/{id}/items ---------------------------------

    public function test_a_catalog_line_takes_description_and_price_from_the_product(): void
    {
        $this->postJson($this->itemsUrl(), ['type' => 'part', 'product_id' => $this->product->id, 'quantity' => '2'])
            ->assertCreated()
            ->assertJsonPath('data.items.0.description', 'Pastillas de freno delanteras')
            ->assertJsonPath('data.items.0.unit_price', '35.50')
            ->assertJsonPath('data.items.0.product', ['id' => $this->product->id, 'code' => 'PF-1001', 'unit' => 'juego'])
            ->assertJsonPath('data.total', '71.00');

        $this->assertStock('3.00');
    }

    public function test_a_catalog_line_keeps_the_description_and_price_it_receives(): void
    {
        $this->postJson($this->itemsUrl(), [
            'type' => 'part',
            'product_id' => $this->product->id,
            'description' => 'Pastillas (precio de cliente frecuente)',
            'quantity' => '1',
            'unit_price' => '30.00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.items.0.description', 'Pastillas (precio de cliente frecuente)')
            ->assertJsonPath('data.items.0.unit_price', '30.00');

        $this->assertStock('4.00');
    }

    public function test_a_line_without_product_does_not_touch_stock(): void
    {
        $this->postJson($this->itemsUrl(), [
            'type' => 'part',
            'description' => 'Espejo comprado para este vehículo',
            'quantity' => '1',
            'unit_price' => '45.00',
        ])
            ->assertCreated()
            ->assertJsonPath('data.items.0.product', null);

        $this->assertStock('5.00');
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_a_line_without_product_needs_description_and_price(): void
    {
        $this->postJson($this->itemsUrl(), ['type' => 'part', 'quantity' => '1'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => 'description'])
            ->assertJsonFragment(['field' => 'unit_price']);
    }

    public function test_insufficient_stock_returns_409_with_the_available_quantity(): void
    {
        $this->postJson($this->itemsUrl(), ['type' => 'part', 'product_id' => $this->product->id, 'quantity' => '6'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')
            ->assertJsonPath('error.message', 'No alcanza la existencia de PF-1001: hay 5 y se necesitan 6.')
            ->assertJsonPath('error.details.0.field', 'quantity')
            ->assertJsonPath('error.details.0.available', '5.00');

        $this->assertDatabaseCount('work_order_items', 0);
        $this->assertStock('5.00');
    }

    public function test_an_inactive_product_returns_409(): void
    {
        $this->product->update(['is_active' => false]);

        $this->postJson($this->itemsUrl(), ['type' => 'part', 'product_id' => $this->product->id, 'quantity' => '1'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'PRODUCT_INACTIVE')
            ->assertJsonPath('error.details.0.field', 'product_id');

        $this->assertDatabaseCount('work_order_items', 0);
    }

    public function test_a_missing_product_is_a_validation_error(): void
    {
        $this->postJson($this->itemsUrl(), ['type' => 'part', 'product_id' => 999999, 'quantity' => '1'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => 'product_id', 'message' => 'El producto seleccionado no existe.']);
    }

    public function test_labor_cannot_carry_a_product(): void
    {
        $this->postJson($this->itemsUrl(), ['type' => 'labor', 'product_id' => $this->product->id, 'quantity' => '1'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => 'type']);

        $this->assertDatabaseCount('work_order_items', 0);
        $this->assertStock('5.00');
    }

    // --- PUT /api/work-orders/{id}/items/{item} ---------------------------

    public function test_update_without_product_id_keeps_the_product_and_moves_the_difference(): void
    {
        $item = $this->addCatalogLine('2');

        $this->putJson($this->itemUrl($item), [
            'type' => 'part',
            'description' => 'Pastillas de freno delanteras',
            'quantity' => '4',
            'unit_price' => '35.50',
        ])
            ->assertOk()
            ->assertJsonPath('data.items.0.quantity', '4.00')
            ->assertJsonPath('data.items.0.product.id', $this->product->id);

        $this->assertStock('1.00');
    }

    public function test_update_with_the_same_product_takes_missing_values_from_it(): void
    {
        $item = $this->addCatalogLine('2');

        $this->putJson($this->itemUrl($item), ['type' => 'part', 'product_id' => $this->product->id, 'quantity' => '1'])
            ->assertOk()
            ->assertJsonPath('data.items.0.description', 'Pastillas de freno delanteras')
            ->assertJsonPath('data.items.0.unit_price', '35.50');

        $this->assertStock('4.00');
    }

    public function test_update_beyond_the_stock_returns_409_and_changes_nothing(): void
    {
        $item = $this->addCatalogLine('2');

        $this->putJson($this->itemUrl($item), ['type' => 'part', 'product_id' => $this->product->id, 'quantity' => '9'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'INSUFFICIENT_STOCK')
            ->assertJsonPath('error.details.0.available', '3.00');

        $this->assertSame('2.00', $item->fresh()->quantity);
        $this->assertStock('3.00');
    }

    public function test_update_cannot_change_the_product(): void
    {
        $item = $this->addCatalogLine('1');
        $other = Product::factory()->create();

        $this->putJson($this->itemUrl($item), ['type' => 'part', 'product_id' => $other->id, 'quantity' => '1'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'ITEM_PRODUCT_LOCKED');

        $this->assertSame($this->product->id, $item->fresh()->product_id);
    }

    // --- Devoluciones -----------------------------------------------------

    public function test_removing_the_line_returns_its_stock(): void
    {
        $item = $this->addCatalogLine('3');

        $this->deleteJson($this->itemUrl($item))
            ->assertOk()
            ->assertJsonCount(0, 'data.items');

        $this->assertStock('5.00');
    }

    public function test_cancelling_the_order_returns_its_stock(): void
    {
        $this->addCatalogLine('3');

        $this->postJson("/api/work-orders/{$this->order->id}/status", ['status' => 'cancelled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonCount(1, 'data.items');

        $this->assertStock('5.00');
    }

    private function addCatalogLine(string $quantity): WorkOrderItem
    {
        $this->postJson($this->itemsUrl(), ['type' => 'part', 'product_id' => $this->product->id, 'quantity' => $quantity])
            ->assertCreated();

        return WorkOrderItem::query()->latest('id')->firstOrFail();
    }

    private function itemsUrl(): string
    {
        return "/api/work-orders/{$this->order->id}/items";
    }

    private function itemUrl(WorkOrderItem $item): string
    {
        return "/api/work-orders/{$this->order->id}/items/{$item->id}";
    }

    private function assertStock(string $expected): void
    {
        $this->assertSame($expected, $this->product->fresh()->stock);
    }
}
