<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * API de órdenes de trabajo (Issue #24). Las reglas en sí se prueban en
 * WorkOrderServiceTest; aquí, que cada ruta las expone con el código HTTP y
 * el formato correctos. El 401 sin sesión lo cubre ProtectedRoutesTest.
 */
class WorkOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->actingAsUser();
    }

    private const SUMMARY_JSON_STRUCTURE = [
        'id', 'folio', 'status', 'status_label', 'fleet_vehicle_id', 'driver_id',
        'vehicle' => ['id', 'plate', 'brand', 'model'],
        // null si el vehículo no tenía conductor al abrir la orden.
        'driver',
        'mileage_in', 'reported_issue', 'total',
        'promised_at', 'started_at', 'completed_at', 'delivered_at', 'cancelled_at',
        'created_at', 'updated_at',
    ];

    private const DETAIL_JSON_STRUCTURE = [
        ...self::SUMMARY_JSON_STRUCTURE,
        'diagnosis', 'notes',
        'creator' => ['id', 'name'],
        'items' => ['*' => ['id', 'type', 'type_label', 'description', 'quantity', 'unit_price', 'subtotal']],
        'allowed_transitions', 'editable', 'items_editable',
    ];

    // --- GET /api/work-orders ---------------------------------------------

    public function test_index_returns_paginated_orders_newest_first_without_items(): void
    {
        $orders = WorkOrder::factory()->count(3)->create();
        WorkOrderItem::factory()->for($orders[0])->create();

        $this->getJson('/api/work-orders')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['*' => self::SUMMARY_JSON_STRUCTURE],
                'links',
                'meta' => ['current_page', 'per_page', 'total'],
            ])
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.*.id', $orders->pluck('id')->reverse()->values()->all())
            ->assertJsonMissingPath('data.0.items');
    }

    public function test_index_filters_by_status_and_vehicle(): void
    {
        $vehicle = FleetVehicle::factory()->create();
        $wanted = WorkOrder::factory()->for($vehicle, 'vehicle')->delivered()->create();
        WorkOrder::factory()->for($vehicle, 'vehicle')->create();
        WorkOrder::factory()->delivered()->create();

        $this->getJson("/api/work-orders?status=delivered&fleet_vehicle_id={$vehicle->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $wanted->id)
            ->assertJsonPath('data.0.status', 'delivered')
            ->assertJsonPath('data.0.status_label', 'Entregada');
    }

    public function test_index_respects_per_page(): void
    {
        WorkOrder::factory()->count(3)->create();

        $this->getJson('/api/work-orders?per_page=2&page=2')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonCount(1, 'data');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidFilters(): iterable
    {
        yield 'estado inexistente' => ['status=paused', 'status'];
        yield 'vehículo inexistente' => ['fleet_vehicle_id=999999', 'fleet_vehicle_id'];
        yield 'per_page mayor que 100' => ['per_page=101', 'per_page'];
    }

    #[DataProvider('invalidFilters')]
    public function test_index_rejects_invalid_filters(string $query, string $field): void
    {
        $this->assertValidationError($this->getJson("/api/work-orders?{$query}"), $field);
    }

    // --- POST /api/work-orders --------------------------------------------

    public function test_store_opens_a_received_order_for_the_session_user(): void
    {
        $driver = Driver::factory()->create(['name' => 'Carlos Rivas', 'license_number' => 'LIC-0001']);
        $vehicle = FleetVehicle::factory()->create(['plate' => 'P512330', 'odometer' => 80_000, 'driver_id' => $driver->id]);
        $promised = now()->addDay()->setTime(17, 0);

        $this->postJson('/api/work-orders', [
            'fleet_vehicle_id' => $vehicle->id,
            'mileage_in' => 80_200,
            'reported_issue' => 'Ruido al frenar.',
            'promised_at' => $promised->toIso8601String(),
            // Se ignoran: el conductor sale del vehículo, el creador de la sesión.
            'driver_id' => 999_999,
            'created_by' => 999_999,
            'status' => 'delivered',
        ])
            ->assertCreated()
            ->assertJsonStructure(['data' => self::DETAIL_JSON_STRUCTURE])
            ->assertJsonPath('data.status', 'received')
            ->assertJsonPath('data.vehicle.plate', 'P512330')
            ->assertJsonPath('data.driver', ['id' => $driver->id, 'name' => 'Carlos Rivas', 'license_number' => 'LIC-0001'])
            ->assertJsonPath('data.creator.id', $this->user->id)
            ->assertJsonPath('data.mileage_in', 80_200)
            ->assertJsonPath('data.promised_at', $promised->toIso8601String())
            ->assertJsonPath('data.items', [])
            ->assertJsonPath('data.total', '0.00');

        // El odómetro es dato de la API.
        $this->assertSame(80_000, $vehicle->fresh()->odometer);
    }

    public function test_store_rejects_an_inactive_vehicle(): void
    {
        $vehicle = FleetVehicle::factory()->inactive()->create(['plate' => 'P512330']);

        $this->postJson('/api/work-orders', $this->payload($vehicle))
            ->assertConflict()
            ->assertJsonPath('error.code', 'FLEET_VEHICLE_INACTIVE')
            ->assertJsonPath('error.details.0.field', 'fleet_vehicle_id');

        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_store_returns_the_folio_built_from_the_id(): void
    {
        $response = $this->postJson('/api/work-orders', $this->payload(FleetVehicle::factory()->create()));

        $id = $response->json('data.id');
        $response->assertJsonPath('data.folio', sprintf('OT-%06d', $id));
    }

    public function test_store_rejects_a_mileage_below_the_vehicle_with_the_field(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);
        $message = 'El kilometraje de entrada no puede ser menor que el último registrado del vehículo (80,000 km).';

        $this->postJson('/api/work-orders', $this->payload($vehicle, ['mileage_in' => 79_000]))
            ->assertUnprocessable()
            ->assertExactJson([
                'error' => [
                    'code' => 'MILEAGE_BELOW_VEHICLE',
                    'message' => $message,
                    'details' => [['field' => 'mileage_in', 'message' => $message]],
                ],
            ]);

        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_store_rejects_a_second_open_order_for_the_vehicle(): void
    {
        $open = WorkOrder::factory()->inProgress()->create();

        $this->postJson('/api/work-orders', $this->payload($open->vehicle))
            ->assertConflict()
            ->assertJsonPath('error.code', 'VEHICLE_HAS_OPEN_WORK_ORDER')
            ->assertJsonPath('error.message', "El vehículo ya tiene una orden abierta: {$open->folio()}. Termínala o cancélala antes de abrir otra.");

        $this->assertDatabaseCount('work_orders', 1);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidStorePayloads(): iterable
    {
        yield 'sin vehículo' => [['fleet_vehicle_id' => null], 'fleet_vehicle_id'];
        yield 'vehículo inexistente' => [['fleet_vehicle_id' => 999_999], 'fleet_vehicle_id'];
        yield 'sin kilometraje' => [['mileage_in' => null], 'mileage_in'];
        yield 'kilometraje negativo' => [['mileage_in' => -1], 'mileage_in'];
        yield 'kilometraje decimal' => [['mileage_in' => 10.5], 'mileage_in'];
        yield 'sin falla' => [['reported_issue' => ''], 'reported_issue'];
        yield 'falla demasiado larga' => [['reported_issue' => str_repeat('a', 2001)], 'reported_issue'];
        yield 'fecha prometida inválida' => [['promised_at' => 'mañana'], 'promised_at'];
        yield 'fecha prometida en el pasado' => [['promised_at' => '2020-01-01'], 'promised_at'];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidStorePayloads')]
    public function test_store_validates_the_payload(array $override, string $field): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 1_000]);

        $this->assertValidationError($this->postJson('/api/work-orders', $this->payload($vehicle, $override)), $field);
        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        $vehicle = FleetVehicle::factory()->create();

        $this->postJson('/api/work-orders', $this->payload($vehicle, ['mileage_in' => -1, 'promised_at' => '2020-01-01']))
            ->assertUnprocessable()
            ->assertJsonFragment(['field' => 'mileage_in', 'message' => 'El campo kilometraje de entrada no puede ser menor que 0.'])
            ->assertJsonFragment(['field' => 'promised_at', 'message' => 'La fecha prometida no puede ser anterior a hoy.']);
    }

    public function test_store_accepts_today_as_promised_date(): void
    {
        $this->postJson('/api/work-orders', $this->payload(FleetVehicle::factory()->create(), ['promised_at' => now()->toDateString()]))
            ->assertCreated();
    }

    // --- GET /api/fleet/vehicles/{id}/workshop ----------------------------

    public function test_workshop_status_tells_the_last_mileage_and_the_open_order(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);
        $open = WorkOrder::factory()->for($vehicle, 'vehicle')->create(['mileage_in' => 80_500]);

        $this->getJson("/api/fleet/vehicles/{$vehicle->id}/workshop")
            ->assertOk()
            ->assertExactJson(['data' => [
                'is_active' => true,
                'last_mileage' => 80_500,
                'open_work_order' => ['id' => $open->id, 'folio' => $open->folio(), 'status' => 'received'],
            ]]);
    }

    public function test_workshop_status_of_a_missing_vehicle_is_not_found(): void
    {
        $this->getJson('/api/fleet/vehicles/999999/workshop')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FLEET_VEHICLE_NOT_FOUND');
    }

    // --- GET /api/work-orders/{id} ----------------------------------------

    public function test_show_returns_the_order_with_items_and_exact_totals(): void
    {
        $order = WorkOrder::factory()->create();
        WorkOrderItem::factory()->labor()->for($order)->create(['quantity' => '1.25', 'unit_price' => '19.99']);
        WorkOrderItem::factory()->part()->for($order)->create(['quantity' => '3', 'unit_price' => '0.10']);

        $this->getJson("/api/work-orders/{$order->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => self::DETAIL_JSON_STRUCTURE])
            ->assertJsonPath('data.items.0.type', 'labor')
            ->assertJsonPath('data.items.0.type_label', 'Mano de obra')
            ->assertJsonPath('data.items.0.quantity', '1.25')
            ->assertJsonPath('data.items.0.unit_price', '19.99')
            ->assertJsonPath('data.items.0.subtotal', '24.99')
            ->assertJsonPath('data.items.1.subtotal', '0.30')
            ->assertJsonPath('data.total', '25.29');
    }

    public function test_index_total_matches_the_detail_total(): void
    {
        $order = WorkOrder::factory()->create();
        WorkOrderItem::factory()->for($order)->create(['quantity' => '2.50', 'unit_price' => '1.01']);

        $this->getJson('/api/work-orders')->assertJsonPath('data.0.total', '2.53');
        $this->getJson("/api/work-orders/{$order->id}")->assertJsonPath('data.total', '2.53');
    }

    /**
     * @return array<string, array{string, list<string>, bool, bool}>
     */
    public static function permissionsByStatus(): array
    {
        return [
            'recibida' => ['received', ['in_progress', 'cancelled'], true, true],
            'en proceso' => ['in_progress', ['completed', 'cancelled'], true, true],
            'terminada' => ['completed', ['delivered'], true, false],
            'entregada' => ['delivered', [], false, false],
            'cancelada' => ['cancelled', [], false, false],
        ];
    }

    /**
     * @param  list<string>  $transitions
     */
    #[DataProvider('permissionsByStatus')]
    public function test_show_tells_what_can_be_done_in_each_status(
        string $status,
        array $transitions,
        bool $editable,
        bool $itemsEditable,
    ): void {
        $order = WorkOrder::factory()->create(['status' => $status]);

        $this->getJson("/api/work-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.allowed_transitions', $transitions)
            ->assertJsonPath('data.editable', $editable)
            ->assertJsonPath('data.items_editable', $itemsEditable);
    }

    public function test_change_status_returns_the_new_permissions(): void
    {
        $order = WorkOrder::factory()->inProgress()->create();

        $this->postJson("/api/work-orders/{$order->id}/status", ['status' => 'completed'])
            ->assertOk()
            ->assertJsonPath('data.allowed_transitions', ['delivered'])
            ->assertJsonPath('data.editable', true)
            ->assertJsonPath('data.items_editable', false);
    }

    public function test_show_returns_404_for_a_missing_order(): void
    {
        $this->assertWorkOrderNotFound($this->getJson('/api/work-orders/999999'));
    }

    public function test_non_numeric_id_returns_404(): void
    {
        $this->getJson('/api/work-orders/abc')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    // --- PUT /api/work-orders/{id} ----------------------------------------

    public function test_update_replaces_the_editable_fields(): void
    {
        $order = WorkOrder::factory()->create(['diagnosis' => 'Previo', 'notes' => 'Previo']);

        $this->putJson("/api/work-orders/{$order->id}", [
            'reported_issue' => 'Ruido y vibración al frenar.',
            'diagnosis' => 'Discos delanteros rayados.',
            'promised_at' => '2026-01-15 10:00:00',
            'mileage_in' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('data.reported_issue', 'Ruido y vibración al frenar.')
            ->assertJsonPath('data.diagnosis', 'Discos delanteros rayados.')
            // PUT reemplaza: lo opcional que no se envía queda vacío.
            ->assertJsonPath('data.notes', null)
            ->assertJsonPath('data.mileage_in', $order->mileage_in);

        $this->assertSame('2026-01-15 10:00:00', $order->fresh()->promised_at->format('Y-m-d H:i:s'));
    }

    public function test_update_requires_the_reported_issue(): void
    {
        $order = WorkOrder::factory()->create();

        $this->assertValidationError($this->putJson("/api/work-orders/{$order->id}", ['diagnosis' => 'x']), 'reported_issue');
    }

    public function test_update_rejects_a_closed_order(): void
    {
        $order = WorkOrder::factory()->delivered()->create();

        $this->putJson("/api/work-orders/{$order->id}", ['reported_issue' => 'Tarde.'])
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'WORK_ORDER_CLOSED',
                    'message' => 'La orden está entregada y ya no se puede editar.',
                    'details' => [],
                ],
            ]);
    }

    public function test_update_returns_404_for_a_missing_order(): void
    {
        $this->assertWorkOrderNotFound($this->putJson('/api/work-orders/999999', ['reported_issue' => 'x']));
    }

    // --- POST /api/work-orders/{id}/status --------------------------------

    public function test_change_status_moves_the_order_and_saves_the_date(): void
    {
        $order = WorkOrder::factory()->create();
        Carbon::setTestNow('2026-12-10 09:30:00');

        $this->postJson("/api/work-orders/{$order->id}/status", ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonStructure(['data' => self::DETAIL_JSON_STRUCTURE])
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.status_label', 'En proceso')
            ->assertJsonPath('data.started_at', Carbon::now()->toIso8601String());
    }

    public function test_change_status_rejects_an_invalid_transition(): void
    {
        $order = WorkOrder::factory()->create();

        $this->postJson("/api/work-orders/{$order->id}/status", ['status' => 'delivered'])
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'WORK_ORDER_INVALID_TRANSITION',
                    'message' => 'Una orden recibida no puede pasar a entregada.',
                    'details' => [],
                ],
            ]);

        $this->assertSame(WorkOrderStatus::Received, $order->fresh()->status);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidStatusPayloads(): iterable
    {
        yield 'sin estado' => [[]];
        yield 'estado inexistente' => [['status' => 'paused']];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidStatusPayloads')]
    public function test_change_status_validates_the_status(array $payload): void
    {
        $order = WorkOrder::factory()->create();

        $this->assertValidationError($this->postJson("/api/work-orders/{$order->id}/status", $payload), 'status');
    }

    public function test_change_status_returns_404_for_a_missing_order(): void
    {
        $this->assertWorkOrderNotFound($this->postJson('/api/work-orders/999999/status', ['status' => 'in_progress']));
    }

    // --- Sin borrado ------------------------------------------------------

    public function test_orders_cannot_be_deleted(): void
    {
        $order = WorkOrder::factory()->create();

        $this->deleteJson("/api/work-orders/{$order->id}")
            ->assertMethodNotAllowed()
            ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');

        $this->assertDatabaseHas('work_orders', ['id' => $order->id]);
    }

    // --- Ayudantes --------------------------------------------------------

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payload(FleetVehicle $vehicle, array $override = []): array
    {
        return [
            'fleet_vehicle_id' => $vehicle->id,
            'mileage_in' => $vehicle->odometer ?? 0,
            'reported_issue' => 'Revisión general.',
            ...$override,
        ];
    }

    private function assertWorkOrderNotFound(TestResponse $response): void
    {
        $response->assertNotFound()->assertExactJson([
            'error' => [
                'code' => 'WORK_ORDER_NOT_FOUND',
                'message' => 'Orden de trabajo no encontrada.',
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
