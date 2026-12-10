<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Exceptions\ProductInactiveException;
use App\Modules\Inventory\Exceptions\ProductNotFoundException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Services\StockService;
use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Exceptions\ItemProductLockedException;
use App\Modules\WorkOrders\Exceptions\LaborItemWithProductException;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Modules\WorkOrders\Services\WorkOrderService;
use App\Shared\Support\Decimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Reglas de existencia (Issue #41), sin pasar por HTTP: entradas, ajustes y
 * los repuestos que salen y vuelven con las órdenes de trabajo.
 */
class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    private StockService $stock;

    private WorkOrderService $orders;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->stock = $this->app->make(StockService::class);
        $this->orders = $this->app->make(WorkOrderService::class);
        $this->userId = User::factory()->create()->id;
    }

    // --- Entradas y ajustes -------------------------------------------------

    public function test_entry_adds_stock_and_updates_the_cost(): void
    {
        $product = Product::factory()->create(['cost' => '5.00']);

        $movement = $this->stock->registerEntry($product->id, '12.5', '6.40', 'Factura 123', $this->userId);

        $this->assertSame(StockMovementType::Entry, $movement->type);
        $this->assertSame('12.50', $movement->quantity);
        $this->assertSame('12.50', $movement->stock_after);
        $this->assertSame('6.40', $movement->unit_cost);
        $this->assertSame('Factura 123', $movement->reason);
        $this->assertSame($this->userId, $movement->created_by);
        $this->assertNull($movement->work_order_id);
        $this->assertSame('12.50', $product->fresh()->stock);
        $this->assertSame('6.40', $product->fresh()->cost);
    }

    public function test_entries_accumulate(): void
    {
        $product = $this->productWithStock('3');

        $this->stock->registerEntry($product->id, '2', '5.00', null, $this->userId);

        $this->assertSame('5.00', $product->fresh()->stock);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function adjustments(): iterable
    {
        yield 'faltan piezas' => ['10', '7', '-3.00'];
        yield 'sobran piezas' => ['10', '12.5', '2.50'];
        yield 'no queda ninguna' => ['10', '0', '-10.00'];
    }

    #[DataProvider('adjustments')]
    public function test_adjustment_records_the_difference_with_the_count(string $stock, string $counted, string $difference): void
    {
        $product = $this->productWithStock($stock);

        $movement = $this->stock->adjust($product->id, $counted, 'Conteo de fin de mes', $this->userId);

        $this->assertSame(StockMovementType::Adjustment, $movement->type);
        $this->assertSame($difference, $movement->quantity);
        $this->assertSame(Decimal::normalize($counted), $movement->stock_after);
        $this->assertSame('Conteo de fin de mes', $movement->reason);
        $this->assertNull($movement->unit_cost);
        $this->assertSame(Decimal::normalize($counted), $product->fresh()->stock);
    }

    public function test_adjustment_that_matches_the_stock_records_nothing(): void
    {
        $product = $this->productWithStock('4');

        $this->assertNull($this->stock->adjust($product->id, '4.00', 'Conteo', $this->userId));
        $this->assertSame(1, $product->movements()->count());
    }

    public function test_invalid_quantities_are_rejected(): void
    {
        $product = $this->productWithStock('4');

        $attempts = [
            'entrada en cero' => fn () => $this->stock->registerEntry($product->id, '0', '1.00', null, $this->userId),
            'entrada negativa' => fn () => $this->stock->registerEntry($product->id, '-2', '1.00', null, $this->userId),
            'conteo negativo' => fn () => $this->stock->adjust($product->id, '-1', 'Conteo', $this->userId),
        ];

        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                $this->fail("Se esperaba InvalidArgumentException: {$name}.");
            } catch (InvalidArgumentException) {
                $this->assertSame('4.00', $product->fresh()->stock, $name);
            }
        }
    }

    public function test_missing_product_fails(): void
    {
        $this->expectException(ProductNotFoundException::class);

        $this->stock->registerEntry(999_999, '1', '1.00', null, $this->userId);
    }

    // --- Con las órdenes ----------------------------------------------------

    #[DataProvider('openStatuses')]
    public function test_adding_a_catalog_part_takes_it_out_of_stock(WorkOrderStatus $status): void
    {
        $product = $this->productWithStock('10');
        $order = WorkOrder::factory()->create(['status' => $status]);

        $item = $this->addPart($order, $product, '3');

        $this->assertSame('7.00', $product->fresh()->stock);
        $movement = $this->lastMovement($product);
        $this->assertSame(StockMovementType::WorkOrderOut, $movement->type);
        $this->assertSame('-3.00', $movement->quantity);
        $this->assertSame('7.00', $movement->stock_after);
        $this->assertSame($order->id, $movement->work_order_id);
        $this->assertSame($item->id, $movement->work_order_item_id);
        $this->assertSame($this->userId, $movement->created_by);
    }

    public function test_a_line_can_take_all_the_stock(): void
    {
        $product = $this->productWithStock('2.5');

        $this->addPart(WorkOrder::factory()->create(), $product, '2.5');

        $this->assertSame('0.00', $product->fresh()->stock);
    }

    public function test_insufficient_stock_rejects_the_line_and_changes_nothing(): void
    {
        $product = $this->productWithStock('2', ['code' => 'FIL-123']);
        $order = WorkOrder::factory()->create();

        try {
            $this->addPart($order, $product, '3');
            $this->fail('Se esperaba InsufficientStockException.');
        } catch (InsufficientStockException $e) {
            $this->assertSame(409, $e->status());
            $this->assertSame('INSUFFICIENT_STOCK', $e->errorCode());
            $this->assertSame('No alcanza la existencia de FIL-123: hay 2 y se necesitan 3.', $e->getMessage());
            $this->assertSame([[
                'field' => 'quantity',
                'message' => $e->getMessage(),
                'available' => '2.00',
            ]], $e->details());
        }

        $this->assertSame('2.00', $product->fresh()->stock);
        $this->assertSame(0, $order->items()->count());
        $this->assertSame(1, $product->movements()->count());
    }

    public function test_inactive_product_cannot_be_added(): void
    {
        $product = $this->productWithStock('5');
        $product->update(['is_active' => false]);
        $order = WorkOrder::factory()->create();

        try {
            $this->addPart($order, $product, '1');
            $this->fail('Se esperaba ProductInactiveException.');
        } catch (ProductInactiveException $e) {
            $this->assertSame('PRODUCT_INACTIVE', $e->errorCode());
            $this->assertSame('product_id', $e->details()[0]['field']);
        }

        $this->assertSame('5.00', $product->fresh()->stock);
        $this->assertSame(0, $order->items()->count());
    }

    public function test_missing_product_rejects_the_line(): void
    {
        $order = WorkOrder::factory()->create();

        try {
            $this->orders->addItem($order->id, $this->partData(999_999, '1'), $this->userId);
            $this->fail('Se esperaba ProductNotFoundException.');
        } catch (ProductNotFoundException) {
            $this->assertSame(0, $order->items()->count());
        }
    }

    public function test_labor_line_cannot_carry_a_product(): void
    {
        $product = $this->productWithStock('5');
        $order = WorkOrder::factory()->create();

        try {
            $this->orders->addItem($order->id, [
                ...$this->partData($product->id, '1'),
                'type' => WorkOrderItemType::Labor,
            ], $this->userId);
            $this->fail('Se esperaba LaborItemWithProductException.');
        } catch (LaborItemWithProductException $e) {
            $this->assertSame(422, $e->status());
        }

        $this->assertSame('5.00', $product->fresh()->stock);
        $this->assertSame(0, $order->items()->count());
    }

    public function test_part_outside_the_catalog_does_not_touch_the_inventory(): void
    {
        $order = WorkOrder::factory()->create();

        $item = $this->orders->addItem($order->id, [
            'type' => WorkOrderItemType::Part,
            'description' => 'Espejo comprado para este vehículo',
            'quantity' => '1',
            'unit_price' => '45.00',
        ], $this->userId);
        $this->orders->updateItem($order->id, $item->id, ['quantity' => '2'], $this->userId);
        $this->orders->removeItem($order->id, $item->id, $this->userId);

        $this->assertSame(0, StockMovement::query()->count());
    }

    /**
     * @return iterable<string, array{string, string, StockMovementType, string}>
     */
    public static function quantityChanges(): iterable
    {
        yield 'sube: sale la diferencia' => ['5', '3.00', StockMovementType::WorkOrderOut, '-2.00'];
        yield 'baja: vuelve la diferencia' => ['1.5', '6.50', StockMovementType::WorkOrderReturn, '1.50'];
    }

    #[DataProvider('quantityChanges')]
    public function test_changing_the_quantity_moves_only_the_difference(string $newQuantity, string $stock, StockMovementType $type, string $quantity): void
    {
        $product = $this->productWithStock('8');
        $order = WorkOrder::factory()->create();
        $item = $this->addPart($order, $product, '3');

        $this->orders->updateItem($order->id, $item->id, ['quantity' => $newQuantity], $this->userId);

        $this->assertSame($stock, $product->fresh()->stock);
        $movement = $this->lastMovement($product);
        $this->assertSame($type, $movement->type);
        $this->assertSame($quantity, $movement->quantity);
        $this->assertSame($item->id, $movement->work_order_item_id);
    }

    public function test_editing_without_changing_the_quantity_records_nothing(): void
    {
        $product = $this->productWithStock('8');
        $order = WorkOrder::factory()->create();
        $item = $this->addPart($order, $product, '3');

        $this->orders->updateItem($order->id, $item->id, ['quantity' => '3.00', 'unit_price' => '12.00', 'description' => 'Con descuento'], $this->userId);

        $this->assertSame('5.00', $product->fresh()->stock);
        $this->assertSame(2, $product->movements()->count());
        $this->assertSame('12.00', $item->fresh()->unit_price);
    }

    public function test_raising_the_quantity_beyond_the_stock_changes_nothing(): void
    {
        $product = $this->productWithStock('4');
        $order = WorkOrder::factory()->create();
        $item = $this->addPart($order, $product, '3');

        try {
            $this->orders->updateItem($order->id, $item->id, ['quantity' => '5'], $this->userId);
            $this->fail('Se esperaba InsufficientStockException.');
        } catch (InsufficientStockException $e) {
            $this->assertSame('1.00', $e->available);
            $this->assertSame('2.00', $e->requested);
        }

        $this->assertSame('1.00', $product->fresh()->stock);
        $this->assertSame('3.00', $item->fresh()->quantity);
    }

    public function test_removing_the_line_returns_its_parts(): void
    {
        $product = $this->productWithStock('8');
        $order = WorkOrder::factory()->create();
        $item = $this->addPart($order, $product, '3');

        $this->orders->removeItem($order->id, $item->id, $this->userId);

        $this->assertSame('8.00', $product->fresh()->stock);
        $movement = $this->lastMovement($product);
        $this->assertSame(StockMovementType::WorkOrderReturn, $movement->type);
        $this->assertSame('3.00', $movement->quantity);
        // La línea ya no existe, pero el movimiento conserva su orden.
        $this->assertSame($order->id, $movement->work_order_id);
        $this->assertNull($movement->work_order_item_id);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function productChanges(): iterable
    {
        yield 'otro producto' => [['product_id' => 'other']];
        yield 'sin producto' => [['product_id' => null]];
        yield 'mano de obra' => [['type' => WorkOrderItemType::Labor]];
        yield 'mano de obra como texto' => [['type' => 'labor']];
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[DataProvider('productChanges')]
    public function test_a_catalog_line_keeps_its_product_and_type(array $change): void
    {
        $product = $this->productWithStock('8');
        $other = $this->productWithStock('8');
        $order = WorkOrder::factory()->create();
        $item = $this->addPart($order, $product, '3');
        if (($change['product_id'] ?? null) === 'other') {
            $change['product_id'] = $other->id;
        }

        $this->expectException(ItemProductLockedException::class);

        try {
            $this->orders->updateItem($order->id, $item->id, [...$change, 'quantity' => '1'], $this->userId);
        } finally {
            $this->assertSame($product->id, $item->fresh()->product_id);
            $this->assertSame(WorkOrderItemType::Part, $item->fresh()->type);
            $this->assertSame('3.00', $item->fresh()->quantity);
            $this->assertSame('5.00', $product->fresh()->stock);
            $this->assertSame('8.00', $other->fresh()->stock);
        }
    }

    public function test_the_same_product_sent_as_text_is_accepted(): void
    {
        $product = $this->productWithStock('8');
        $order = WorkOrder::factory()->create();
        $item = $this->addPart($order, $product, '3');

        $this->orders->updateItem($order->id, $item->id, ['product_id' => (string) $product->id, 'quantity' => '4'], $this->userId);

        $this->assertSame('4.00', $product->fresh()->stock);
    }

    public function test_a_line_outside_the_catalog_cannot_gain_a_product(): void
    {
        $product = $this->productWithStock('8');
        $order = WorkOrder::factory()->create();
        $item = WorkOrderItem::factory()->part()->for($order)->create();

        $this->expectException(ItemProductLockedException::class);

        $this->orders->updateItem($order->id, $item->id, ['product_id' => $product->id], $this->userId);
    }

    #[DataProvider('openStatuses')]
    public function test_cancelling_returns_every_catalog_part_and_keeps_the_lines(WorkOrderStatus $status): void
    {
        $filter = $this->productWithStock('10');
        $oil = $this->productWithStock('20');
        $order = WorkOrder::factory()->create(['status' => $status]);
        $this->addPart($order, $oil, '4.5');
        $this->addPart($order, $filter, '1');
        $this->addPart($order, $oil, '1');
        WorkOrderItem::factory()->labor()->for($order)->create();

        $this->orders->changeStatus($order->id, WorkOrderStatus::Cancelled, $this->userId);

        $this->assertSame('10.00', $filter->fresh()->stock);
        $this->assertSame('20.00', $oil->fresh()->stock);
        $returns = StockMovement::query()
            ->where('type', StockMovementType::WorkOrderReturn)
            ->orderBy('id')
            ->get();
        $this->assertSame(['4.50', '1.00', '1.00'], $returns->pluck('quantity')->all());
        $this->assertSame([$order->id], $returns->pluck('work_order_id')->unique()->values()->all());
        $this->assertSame(4, $order->items()->count());
    }

    /**
     * @return iterable<string, array{string, WorkOrderStatus}>
     */
    public static function nonCancellingTransitions(): iterable
    {
        yield 'terminar' => ['in_progress', WorkOrderStatus::Completed];
        yield 'entregar' => ['completed', WorkOrderStatus::Delivered];
        yield 'iniciar' => ['received', WorkOrderStatus::InProgress];
    }

    #[DataProvider('nonCancellingTransitions')]
    public function test_other_status_changes_do_not_move_stock(string $from, WorkOrderStatus $target): void
    {
        $product = $this->productWithStock('10');
        $order = WorkOrder::factory()->create(['status' => WorkOrderStatus::Received]);
        $this->addPart($order, $product, '3');
        $order->forceFill(['status' => WorkOrderStatus::from($from)])->save();

        $this->orders->changeStatus($order->id, $target, $this->userId);

        $this->assertSame('7.00', $product->fresh()->stock);
        $this->assertSame(2, $product->movements()->count());
    }

    // --- Cuadre -------------------------------------------------------------

    public function test_stock_always_matches_the_sum_of_its_movements(): void
    {
        $product = $this->productWithStock('10');
        $first = WorkOrder::factory()->create();
        $second = WorkOrder::factory()->create();

        $line = $this->addPart($first, $product, '3');
        $this->orders->updateItem($first->id, $line->id, ['quantity' => '5.5'], $this->userId);
        $this->orders->updateItem($first->id, $line->id, ['quantity' => '2'], $this->userId);
        $this->stock->adjust($product->id, '7', 'Conteo', $this->userId);
        $this->addPart($second, $product, '1.25');
        $this->addPart($second, $product, '0.75');
        $this->stock->registerEntry($product->id, '4', '6.00', null, $this->userId);
        $this->orders->removeItem($first->id, $line->id, $this->userId);
        $this->orders->changeStatus($second->id, WorkOrderStatus::Cancelled, $this->userId);

        $movements = $product->movements()->orderBy('id')->get();
        $running = '0.00';
        foreach ($movements as $movement) {
            $running = Decimal::add($running, $movement->quantity);
            $this->assertSame($running, $movement->stock_after, "Movimiento {$movement->id}");
        }

        $this->assertSame('13.00', $product->fresh()->stock);
        $this->assertSame($running, $product->fresh()->stock);
        // 1 entrada inicial + 10 operaciones; la cancelación devuelve 2 líneas.
        $this->assertCount(11, $movements);
    }

    // --- Ayudantes ----------------------------------------------------------

    /**
     * @return iterable<string, array{WorkOrderStatus}>
     */
    public static function openStatuses(): iterable
    {
        yield 'recibida' => [WorkOrderStatus::Received];
        yield 'en proceso' => [WorkOrderStatus::InProgress];
    }

    /**
     * Producto con existencia registrada como entrada, igual que en el uso real.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function productWithStock(string $quantity, array $attributes = []): Product
    {
        $product = Product::factory()->create($attributes);
        $this->stock->registerEntry($product->id, $quantity, '5.00', 'Existencia inicial', $this->userId);

        return $product->fresh();
    }

    private function addPart(WorkOrder $order, Product $product, string $quantity): WorkOrderItem
    {
        return $this->orders->addItem($order->id, $this->partData($product->id, $quantity), $this->userId);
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

    private function lastMovement(Product $product): StockMovement
    {
        return $product->movements()->orderByDesc('id')->firstOrFail();
    }
}
