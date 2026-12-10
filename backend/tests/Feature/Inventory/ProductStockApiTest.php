<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Entradas, ajustes e historial de un producto por la API (Issue #42).
 */
class ProductStockApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsUser();
    }

    // --- POST /api/products/{id}/entries ----------------------------------

    public function test_entry_adds_stock_sets_the_cost_and_returns_the_product(): void
    {
        $product = Product::factory()->create(['cost' => '5.00']);

        $this->postJson("/api/products/{$product->id}/entries", [
            'quantity' => '12.5',
            'unit_cost' => 8.25,
            'note' => 'Factura 1234 de Repuestos El Sol',
        ])
            ->assertCreated()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.stock', '12.50')
            ->assertJsonPath('data.cost', '8.25');

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'entry',
            'quantity' => '12.50',
            'stock_after' => '12.50',
            'unit_cost' => '8.25',
            'reason' => 'Factura 1234 de Repuestos El Sol',
            'created_by' => $this->user->id,
        ]);
    }

    public function test_entry_note_is_optional(): void
    {
        $product = Product::factory()->create();

        $this->postJson("/api/products/{$product->id}/entries", ['quantity' => '1', 'unit_cost' => '0'])
            ->assertCreated()
            ->assertJsonPath('data.stock', '1.00');

        $this->assertNull(StockMovement::query()->sole()->reason);
    }

    public static function invalidEntries(): iterable
    {
        yield 'sin cantidad' => [['quantity' => null], 'quantity'];
        yield 'cantidad en cero' => [['quantity' => '0'], 'quantity'];
        yield 'cantidad negativa' => [['quantity' => '-2'], 'quantity'];
        yield 'cantidad con 3 decimales' => [['quantity' => '1.005'], 'quantity'];
        yield 'cantidad fuera de la columna' => [['quantity' => '100000000'], 'quantity'];
        yield 'sin costo' => [['unit_cost' => null], 'unit_cost'];
        yield 'costo negativo' => [['unit_cost' => '-1'], 'unit_cost'];
        yield 'nota demasiado larga' => [['note' => str_repeat('a', 256)], 'note'];
    }

    #[DataProvider('invalidEntries')]
    public function test_entry_validates_the_payload(array $override, string $field): void
    {
        $product = Product::factory()->create();

        $this->assertValidationError(
            $this->postJson("/api/products/{$product->id}/entries", [
                'quantity' => '3',
                'unit_cost' => '10.00',
                ...$override,
            ]),
            $field,
        );

        $this->assertSame('0.00', $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_entry_returns_404_for_a_missing_product(): void
    {
        $this->assertProductNotFound(
            $this->postJson('/api/products/999999/entries', ['quantity' => '1', 'unit_cost' => '1']),
        );
    }

    // --- POST /api/products/{id}/adjustments ------------------------------

    public function test_adjustment_registers_the_difference_and_returns_201(): void
    {
        $product = $this->stocked('10');

        $this->postJson("/api/products/{$product->id}/adjustments", [
            'counted_stock' => '7',
            'reason' => 'Conteo de fin de mes',
        ])
            ->assertCreated()
            ->assertJsonPath('data.stock', '7.00');

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => 'adjustment',
            'quantity' => '-3.00',
            'stock_after' => '7.00',
            'reason' => 'Conteo de fin de mes',
            'created_by' => $this->user->id,
        ]);
    }

    public function test_adjustment_with_no_difference_returns_200_and_records_nothing(): void
    {
        $product = $this->stocked('4');

        $this->postJson("/api/products/{$product->id}/adjustments", [
            'counted_stock' => '4.00',
            'reason' => 'Conteo de fin de mes',
        ])
            ->assertOk()
            ->assertJsonPath('data.stock', '4.00');

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public static function invalidAdjustments(): iterable
    {
        yield 'sin existencia contada' => [['counted_stock' => null], 'counted_stock'];
        yield 'existencia contada negativa' => [['counted_stock' => '-1'], 'counted_stock'];
        yield 'existencia contada con 3 decimales' => [['counted_stock' => '1.005'], 'counted_stock'];
        yield 'sin motivo' => [['reason' => ''], 'reason'];
        yield 'motivo demasiado largo' => [['reason' => str_repeat('a', 256)], 'reason'];
    }

    #[DataProvider('invalidAdjustments')]
    public function test_adjustment_validates_the_payload(array $override, string $field): void
    {
        $product = $this->stocked('5');

        $this->assertValidationError(
            $this->postJson("/api/products/{$product->id}/adjustments", [
                'counted_stock' => '3',
                'reason' => 'Conteo',
                ...$override,
            ]),
            $field,
        );

        $this->assertSame('5.00', $product->fresh()->stock);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_adjustment_returns_404_for_a_missing_product(): void
    {
        $this->assertProductNotFound(
            $this->postJson('/api/products/999999/adjustments', ['counted_stock' => '1', 'reason' => 'Conteo']),
        );
    }

    // --- GET /api/products/{id}/movements ---------------------------------

    public function test_movements_are_listed_newest_first_with_their_order_and_creator(): void
    {
        $product = $this->stocked('10');
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/items", [
            'type' => 'part',
            'product_id' => $product->id,
            'quantity' => '2',
        ])->assertCreated();

        $this->getJson("/api/products/{$product->id}/movements")
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => [
                    'id', 'type', 'type_label', 'quantity', 'stock_after', 'unit_cost', 'reason',
                    'work_order', 'creator' => ['id', 'name'], 'created_at',
                ]],
                'links',
                'meta' => ['current_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.type', 'work_order_out')
            ->assertJsonPath('data.0.type_label', 'Salida a orden')
            ->assertJsonPath('data.0.quantity', '-2.00')
            ->assertJsonPath('data.0.stock_after', '8.00')
            ->assertJsonPath('data.0.work_order', ['id' => $order->id, 'folio' => $order->folio()])
            ->assertJsonPath('data.0.creator.id', $this->user->id)
            ->assertJsonPath('data.1.type', 'entry')
            ->assertJsonPath('data.1.quantity', '10.00')
            ->assertJsonPath('data.1.work_order', null);
    }

    public function test_movements_only_include_the_product_and_respect_per_page(): void
    {
        $product = $this->stocked('1');
        $this->postJson("/api/products/{$product->id}/entries", ['quantity' => '1', 'unit_cost' => '1'])->assertCreated();
        $this->postJson("/api/products/{$product->id}/entries", ['quantity' => '1', 'unit_cost' => '1'])->assertCreated();
        $this->stocked('5');

        $this->getJson("/api/products/{$product->id}/movements?per_page=2")
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.stock_after', '3.00');
    }

    public function test_movements_return_404_for_a_missing_product(): void
    {
        $this->assertProductNotFound($this->getJson('/api/products/999999/movements'));
    }

    public function test_movements_reject_an_invalid_page_size(): void
    {
        $product = Product::factory()->create();

        $this->assertValidationError($this->getJson("/api/products/{$product->id}/movements?per_page=101"), 'per_page');
    }

    /** Producto con existencia registrada como entrada por la API. */
    private function stocked(string $stock): Product
    {
        $product = Product::factory()->create();

        $this->postJson("/api/products/{$product->id}/entries", ['quantity' => $stock, 'unit_cost' => '10.00'])
            ->assertCreated();

        return $product->fresh();
    }

    private function assertProductNotFound(TestResponse $response): void
    {
        $response->assertNotFound()->assertExactJson([
            'error' => ['code' => 'PRODUCT_NOT_FOUND', 'message' => 'Producto no encontrado.', 'details' => []],
        ]);
    }

    private function assertValidationError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => $field]);
    }
}
