<?php

namespace Tests\Feature\WorkOrders;

use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * API de líneas de una orden (Issue #24). Cada respuesta trae la orden
 * completa con el total recalculado.
 */
class WorkOrderItemApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsUser();
    }

    // --- POST /api/work-orders/{id}/items ---------------------------------

    public function test_store_adds_the_item_and_returns_the_order_with_its_new_total(): void
    {
        $order = WorkOrder::factory()->create();
        WorkOrderItem::factory()->for($order)->create(['quantity' => '1', 'unit_price' => '10.00']);

        $this->postJson("/api/work-orders/{$order->id}/items", $this->payload(['quantity' => '1.25', 'unit_price' => '19.99']))
            ->assertCreated()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.1.description', 'Pastillas de freno delanteras')
            ->assertJsonPath('data.items.1.subtotal', '24.99')
            ->assertJsonPath('data.total', '34.99');
    }

    public function test_store_accepts_json_numbers_without_losing_precision(): void
    {
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/items", $this->payload(['quantity' => 3, 'unit_price' => 0.1]))
            ->assertCreated()
            ->assertJsonPath('data.items.0.quantity', '3.00')
            ->assertJsonPath('data.items.0.unit_price', '0.10')
            ->assertJsonPath('data.total', '0.30');
    }

    public function test_store_accepts_a_zero_price(): void
    {
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/items", $this->payload(['unit_price' => '0']))
            ->assertCreated()
            ->assertJsonPath('data.total', '0.00');
    }

    public function test_store_accepts_the_column_maximums(): void
    {
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/items", $this->payload([
            'quantity' => '99999999.99',
            'unit_price' => '9999999999.99',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.total', '999999999899000000.00');
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): iterable
    {
        yield 'sin tipo' => [['type' => null], 'type'];
        yield 'tipo inexistente' => [['type' => 'service'], 'type'];
        yield 'mano de obra' => [['type' => 'labor'], 'type'];
        yield 'sin descripción' => [['description' => ''], 'description'];
        yield 'descripción demasiado larga' => [['description' => str_repeat('a', 256)], 'description'];
        yield 'sin cantidad' => [['quantity' => null], 'quantity'];
        yield 'cantidad en cero' => [['quantity' => '0'], 'quantity'];
        yield 'cantidad negativa' => [['quantity' => '-1'], 'quantity'];
        yield 'cantidad con 3 decimales' => [['quantity' => '1.255'], 'quantity'];
        yield 'cantidad no numérica' => [['quantity' => 'dos'], 'quantity'];
        yield 'cantidad mayor que la columna' => [['quantity' => '100000000'], 'quantity'];
        yield 'sin precio' => [['unit_price' => null], 'unit_price'];
        yield 'precio negativo' => [['unit_price' => '-0.01'], 'unit_price'];
        yield 'precio con 3 decimales' => [['unit_price' => '9.999'], 'unit_price'];
        yield 'precio mayor que la columna' => [['unit_price' => '10000000000'], 'unit_price'];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidPayloads')]
    public function test_store_validates_the_payload(array $override, string $field): void
    {
        $order = WorkOrder::factory()->create();

        $this->assertValidationError($this->postJson("/api/work-orders/{$order->id}/items", $this->payload($override)), $field);
        $this->assertDatabaseCount('work_order_items', 0);
    }

    public function test_decimal_messages_are_in_spanish(): void
    {
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/items", $this->payload(['quantity' => '1.255', 'unit_price' => '-1']))
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'quantity', 'message' => 'La cantidad puede tener como máximo 2 decimales.'])
            ->assertJsonFragment(['field' => 'unit_price', 'message' => 'El campo precio unitario no puede ser menor que 0.']);
    }

    public function test_store_is_rejected_once_the_order_is_completed(): void
    {
        $order = WorkOrder::factory()->completed()->create();

        $this->postJson("/api/work-orders/{$order->id}/items", $this->payload())
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'WORK_ORDER_ITEMS_LOCKED',
                    'message' => 'La orden está terminada: sus líneas solo se cambian mientras está recibida o en proceso.',
                    'details' => [],
                ],
            ]);

        $this->assertDatabaseCount('work_order_items', 0);
    }

    public function test_store_returns_404_for_a_missing_order(): void
    {
        $this->postJson('/api/work-orders/999999/items', $this->payload())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'WORK_ORDER_NOT_FOUND');
    }

    // --- PUT /api/work-orders/{id}/items/{item} ---------------------------

    public function test_update_replaces_the_item_and_returns_the_new_total(): void
    {
        $order = WorkOrder::factory()->inProgress()->create();
        $item = WorkOrderItem::factory()->labor()->for($order)->create();

        $this->putJson("/api/work-orders/{$order->id}/items/{$item->id}", $this->payload([
            'type' => 'part',
            'description' => 'Filtro de aceite',
            'quantity' => '2',
            'unit_price' => '7.50',
        ]))
            ->assertOk()
            ->assertJsonPath('data.items.0.id', $item->id)
            ->assertJsonPath('data.items.0.type', 'part')
            ->assertJsonPath('data.items.0.description', 'Filtro de aceite')
            ->assertJsonPath('data.total', '15.00');
    }

    public function test_an_old_labor_line_can_still_be_edited_but_a_part_does_not_become_labor(): void
    {
        $order = WorkOrder::factory()->create();
        $labor = WorkOrderItem::factory()->labor()->for($order)->create();
        $part = WorkOrderItem::factory()->part()->for($order)->create();
        $payload = $this->payload(['type' => 'labor', 'unit_price' => '20.00']);

        $this->putJson("/api/work-orders/{$order->id}/items/{$labor->id}", $payload)
            ->assertOk()
            ->assertJsonPath('data.items.0.type', 'labor')
            ->assertJsonPath('data.items.0.unit_price', '20.00');
        $this->assertValidationError($this->putJson("/api/work-orders/{$order->id}/items/{$part->id}", $payload), 'type');
    }

    public function test_update_validates_the_full_item(): void
    {
        $order = WorkOrder::factory()->create();
        $item = WorkOrderItem::factory()->for($order)->create();

        $this->assertValidationError(
            $this->putJson("/api/work-orders/{$order->id}/items/{$item->id}", ['quantity' => '2']),
            'description',
        );
    }

    public function test_update_is_rejected_once_the_order_is_delivered(): void
    {
        $order = WorkOrder::factory()->delivered()->create();
        $item = WorkOrderItem::factory()->for($order)->create();

        $this->putJson("/api/work-orders/{$order->id}/items/{$item->id}", $this->payload())
            ->assertConflict()
            ->assertJsonPath('error.code', 'WORK_ORDER_ITEMS_LOCKED');
    }

    public function test_update_of_an_item_from_another_order_returns_404(): void
    {
        $order = WorkOrder::factory()->create();
        $foreign = WorkOrderItem::factory()->create();

        $this->assertItemNotFound($this->putJson("/api/work-orders/{$order->id}/items/{$foreign->id}", $this->payload()));
        $this->assertSame($foreign->description, $foreign->fresh()->description);
    }

    // --- DELETE /api/work-orders/{id}/items/{item} ------------------------

    public function test_destroy_removes_the_item_and_returns_the_order(): void
    {
        $order = WorkOrder::factory()->create();
        $kept = WorkOrderItem::factory()->for($order)->create(['quantity' => '1', 'unit_price' => '5.00']);
        $removed = WorkOrderItem::factory()->for($order)->create();

        $this->deleteJson("/api/work-orders/{$order->id}/items/{$removed->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.id', $kept->id)
            ->assertJsonPath('data.total', '5.00');

        $this->assertDatabaseMissing('work_order_items', ['id' => $removed->id]);
    }

    public function test_destroy_is_rejected_once_the_order_is_cancelled(): void
    {
        $order = WorkOrder::factory()->cancelled()->create();
        $item = WorkOrderItem::factory()->for($order)->create();

        $this->deleteJson("/api/work-orders/{$order->id}/items/{$item->id}")
            ->assertConflict()
            ->assertJsonPath('error.code', 'WORK_ORDER_ITEMS_LOCKED');

        $this->assertDatabaseHas('work_order_items', ['id' => $item->id]);
    }

    public function test_destroy_returns_404_for_a_missing_item(): void
    {
        $order = WorkOrder::factory()->create();

        $this->assertItemNotFound($this->deleteJson("/api/work-orders/{$order->id}/items/999999"));
    }

    public function test_non_numeric_item_id_returns_404(): void
    {
        $order = WorkOrder::factory()->create();

        $this->deleteJson("/api/work-orders/{$order->id}/items/abc")
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // --- Ayudantes --------------------------------------------------------

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(array $override = []): array
    {
        return [
            'type' => 'part',
            'description' => 'Pastillas de freno delanteras',
            'quantity' => '1',
            'unit_price' => '35.50',
            ...$override,
        ];
    }

    private function assertItemNotFound(TestResponse $response): void
    {
        $response->assertNotFound()->assertExactJson([
            'error' => [
                'code' => 'WORK_ORDER_ITEM_NOT_FOUND',
                'message' => 'Línea de la orden no encontrada.',
                'details' => [],
            ],
        ]);
    }

    private function assertValidationError(TestResponse $response, string $field): void
    {
        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => $field]);
    }
}
