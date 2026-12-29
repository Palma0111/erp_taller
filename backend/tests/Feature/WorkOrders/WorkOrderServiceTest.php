<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Fuel\Exceptions\FleetVehicleInactiveException;
use App\Modules\Fuel\Exceptions\FleetVehicleNotFoundException;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Exceptions\InvalidWorkOrderTransitionException;
use App\Modules\WorkOrders\Exceptions\MileageBelowVehicleException;
use App\Modules\WorkOrders\Exceptions\VehicleHasOpenWorkOrderException;
use App\Modules\WorkOrders\Exceptions\WorkOrderClosedException;
use App\Modules\WorkOrders\Exceptions\WorkOrderItemNotFoundException;
use App\Modules\WorkOrders\Exceptions\WorkOrderItemsLockedException;
use App\Modules\WorkOrders\Exceptions\WorkOrderNotFoundException;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Modules\WorkOrders\Services\WorkOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Reglas de negocio de las órdenes de trabajo (Issue #23), sin pasar por HTTP.
 */
class WorkOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private WorkOrderService $service;

    /** Quien hace los cambios; lo exigen las operaciones que pueden mover inventario. */
    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = $this->app->make(WorkOrderService::class);
        $this->userId = User::factory()->create()->id;
    }

    // --- Crear -------------------------------------------------------------

    public function test_create_takes_the_current_driver_and_leaves_the_odometer_alone(): void
    {
        $driver = Driver::factory()->create();
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000, 'driver_id' => $driver->id]);
        $user = User::factory()->create();

        $order = $this->service->create([
            'fleet_vehicle_id' => $vehicle->id,
            'mileage_in' => 80_350,
            'reported_issue' => 'Ruido al frenar.',
            'promised_at' => '2026-12-12 17:00:00',
        ], $user->id);

        $this->assertSame(WorkOrderStatus::Received, $order->status);
        $this->assertSame($vehicle->id, $order->fleet_vehicle_id);
        $this->assertSame($driver->id, $order->driver_id);
        $this->assertSame($user->id, $order->created_by);
        $this->assertSame(80_350, $order->mileage_in);
        $this->assertSame('2026-12-12 17:00:00', $order->promised_at?->format('Y-m-d H:i:s'));
        // El odómetro es dato de la API: la orden no lo cambia.
        $this->assertSame(80_000, $vehicle->fresh()->odometer);
        $this->assertTrue($order->relationLoaded('items'));
        $this->assertTrue($order->relationLoaded('driver'));
    }

    public function test_create_without_a_driver_leaves_it_empty(): void
    {
        $vehicle = FleetVehicle::factory()->create(['driver_id' => null]);

        $this->assertNull($this->createFor($vehicle)->driver_id);
    }

    public function test_create_accepts_the_same_mileage_as_the_vehicle(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);

        $order = $this->createFor($vehicle, mileage: 80_000);

        $this->assertSame(80_000, $order->mileage_in);
    }

    public function test_create_rejects_a_mileage_below_the_odometer(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);

        try {
            $this->createFor($vehicle, mileage: 79_999);
            $this->fail('Se esperaba MileageBelowVehicleException.');
        } catch (MileageBelowVehicleException $e) {
            $this->assertSame(422, $e->status());
            $this->assertSame('mileage_in', $e->details()[0]['field']);
            $this->assertStringContainsString('80,000 km', $e->getMessage());
        }

        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_create_rejects_a_mileage_below_a_previous_order(): void
    {
        // La API todavía no trae el kilometraje que se anotó en la visita anterior.
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);
        WorkOrder::factory()->delivered()->for($vehicle, 'vehicle')->create(['mileage_in' => 85_000]);

        $this->expectException(MileageBelowVehicleException::class);
        $this->expectExceptionMessage('85,000 km');

        $this->createFor($vehicle, mileage: 84_999);
    }

    public function test_a_cancelled_order_does_not_raise_the_minimum_mileage(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);
        WorkOrder::factory()->cancelled()->for($vehicle, 'vehicle')->create(['mileage_in' => 800_000]);

        $this->assertSame(80_100, $this->createFor($vehicle, mileage: 80_100)->mileage_in);
    }

    public function test_create_without_odometer_nor_orders_accepts_any_mileage(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => null]);

        $this->assertSame(0, $this->createFor($vehicle, mileage: 0)->mileage_in);
    }

    public function test_create_rejects_an_inactive_vehicle(): void
    {
        $vehicle = FleetVehicle::factory()->inactive()->create(['plate' => 'P512330']);

        try {
            $this->createFor($vehicle);
            $this->fail('Se esperaba FleetVehicleInactiveException.');
        } catch (FleetVehicleInactiveException $e) {
            $this->assertSame(409, $e->status());
            $this->assertSame('fleet_vehicle_id', $e->details()[0]['field']);
            $this->assertStringContainsString('P512330', $e->getMessage());
        }

        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_create_fails_for_a_missing_vehicle(): void
    {
        $this->expectException(FleetVehicleNotFoundException::class);

        $this->service->create(
            ['fleet_vehicle_id' => 999_999, 'mileage_in' => 1, 'reported_issue' => 'Revisión.'],
            User::factory()->create()->id,
        );
    }

    #[DataProvider('openStatuses')]
    public function test_create_rejects_a_second_open_order_for_the_vehicle(WorkOrderStatus $status): void
    {
        $existing = WorkOrder::factory()->create(['status' => $status]);

        try {
            $this->createFor($existing->vehicle);
            $this->fail('Se esperaba VehicleHasOpenWorkOrderException.');
        } catch (VehicleHasOpenWorkOrderException $e) {
            $this->assertSame(409, $e->status());
            $this->assertStringContainsString($existing->folio(), $e->getMessage());
        }

        $this->assertDatabaseCount('work_orders', 1);
    }

    /**
     * Terminada ya no está abierta: el vehículo espera la entrega, pero puede
     * entrar otra vez.
     *
     * @return iterable<string, array{WorkOrderStatus}>
     */
    public static function notOpenStatuses(): iterable
    {
        yield 'terminada' => [WorkOrderStatus::Completed];
        yield 'entregada' => [WorkOrderStatus::Delivered];
        yield 'cancelada' => [WorkOrderStatus::Cancelled];
    }

    #[DataProvider('notOpenStatuses')]
    public function test_create_allows_a_new_order_once_the_previous_one_is_not_open(WorkOrderStatus $status): void
    {
        $existing = WorkOrder::factory()->create(['status' => $status]);

        $this->createFor($existing->vehicle);

        $this->assertDatabaseCount('work_orders', 2);
    }

    public function test_an_open_order_of_another_vehicle_does_not_block(): void
    {
        WorkOrder::factory()->create();

        $this->createFor(FleetVehicle::factory()->create());

        $this->assertDatabaseCount('work_orders', 2);
    }

    public function test_the_order_keeps_its_driver_when_the_vehicle_gets_another(): void
    {
        $vehicle = FleetVehicle::factory()->create(['driver_id' => Driver::factory()->create()->id]);
        $order = $this->createFor($vehicle);
        $originalDriver = $order->driver_id;

        // Lo hace la sincronización cuando la API asigna otro conductor.
        $vehicle->forceFill(['driver_id' => Driver::factory()->create()->id])->save();

        $this->assertSame($originalDriver, $order->fresh()->driver_id);
        $this->assertNotSame($originalDriver, $vehicle->fresh()->driver_id);
    }

    // --- Estado del taller por vehículo ------------------------------------

    public function test_workshop_status_gives_the_last_mileage_and_the_open_order(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000]);
        $open = WorkOrder::factory()->inProgress()->for($vehicle, 'vehicle')->create(['mileage_in' => 81_000]);

        $this->assertSame([
            'is_active' => true,
            'last_mileage' => 81_000,
            'open_work_order' => ['id' => $open->id, 'folio' => $open->folio(), 'status' => 'in_progress'],
        ], $this->service->workshopStatus($vehicle->id));
    }

    public function test_workshop_status_of_a_vehicle_without_orders(): void
    {
        $vehicle = FleetVehicle::factory()->inactive()->create(['odometer' => null]);

        $this->assertSame(
            ['is_active' => false, 'last_mileage' => null, 'open_work_order' => null],
            $this->service->workshopStatus($vehicle->id),
        );
    }

    public function test_workshop_status_fails_for_a_missing_vehicle(): void
    {
        $this->expectException(FleetVehicleNotFoundException::class);

        $this->service->workshopStatus(999_999);
    }

    // --- Estados -----------------------------------------------------------

    /**
     * @return iterable<string, array{string, WorkOrderStatus, string}>
     */
    public static function validTransitions(): iterable
    {
        yield 'recibida → en proceso' => ['received', WorkOrderStatus::InProgress, 'started_at'];
        yield 'recibida → cancelada' => ['received', WorkOrderStatus::Cancelled, 'cancelled_at'];
        yield 'en proceso → terminada' => ['inProgress', WorkOrderStatus::Completed, 'completed_at'];
        yield 'en proceso → cancelada' => ['inProgress', WorkOrderStatus::Cancelled, 'cancelled_at'];
        yield 'terminada → entregada' => ['completed', WorkOrderStatus::Delivered, 'delivered_at'];
    }

    #[DataProvider('validTransitions')]
    public function test_valid_transition_changes_status_and_saves_its_date(string $state, WorkOrderStatus $target, string $column): void
    {
        $order = $this->orderIn($state);
        Carbon::setTestNow('2026-12-10 09:30:00');

        $updated = $this->service->changeStatus($order->id, $target, $this->userId);

        $this->assertSame($target, $updated->status);
        $this->assertSame('2026-12-10 09:30:00', $updated->{$column}?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('work_orders', ['id' => $order->id, 'status' => $target->value]);
    }

    /**
     * Una muestra de saltos inválidos; WorkOrderStatusTest recorre las 25 combinaciones.
     *
     * @return iterable<string, array{string, WorkOrderStatus}>
     */
    public static function invalidTransitions(): iterable
    {
        yield 'recibida → terminada' => ['received', WorkOrderStatus::Completed];
        yield 'recibida → entregada' => ['received', WorkOrderStatus::Delivered];
        yield 'recibida → recibida' => ['received', WorkOrderStatus::Received];
        yield 'en proceso → recibida' => ['inProgress', WorkOrderStatus::Received];
        yield 'en proceso → entregada' => ['inProgress', WorkOrderStatus::Delivered];
        yield 'terminada → cancelada' => ['completed', WorkOrderStatus::Cancelled];
        yield 'terminada → en proceso' => ['completed', WorkOrderStatus::InProgress];
        yield 'entregada → cancelada' => ['delivered', WorkOrderStatus::Cancelled];
        yield 'cancelada → en proceso' => ['cancelled', WorkOrderStatus::InProgress];
    }

    #[DataProvider('invalidTransitions')]
    public function test_invalid_transition_is_rejected_and_changes_nothing(string $state, WorkOrderStatus $target): void
    {
        $order = $this->orderIn($state);
        $before = $order->fresh()->getAttributes();

        try {
            $this->service->changeStatus($order->id, $target, $this->userId);
            $this->fail('Se esperaba InvalidWorkOrderTransitionException.');
        } catch (InvalidWorkOrderTransitionException $e) {
            $this->assertSame(409, $e->status());
        }

        $this->assertSame($before, $order->fresh()->getAttributes());
    }

    public function test_transition_message_names_both_states(): void
    {
        $order = WorkOrder::factory()->create();

        $this->expectExceptionMessage('Una orden recibida no puede pasar a entregada.');

        $this->service->changeStatus($order->id, WorkOrderStatus::Delivered, $this->userId);
    }

    public function test_change_status_fails_for_a_missing_order(): void
    {
        $this->expectException(WorkOrderNotFoundException::class);

        $this->service->changeStatus(999_999, WorkOrderStatus::InProgress, $this->userId);
    }

    // --- Editar ------------------------------------------------------------

    public function test_update_changes_only_the_editable_fields(): void
    {
        $order = WorkOrder::factory()->create();

        $updated = $this->service->update($order->id, [
            'reported_issue' => 'Ruido y vibración al frenar.',
            'diagnosis' => 'Discos delanteros rayados.',
            'notes' => 'El conductor espera en el taller.',
            'promised_at' => '2026-12-11 12:00:00',
            'status' => 'delivered',
            'mileage_in' => 1,
            'fleet_vehicle_id' => 999_999,
            'driver_id' => 999_999,
        ]);

        $this->assertSame('Ruido y vibración al frenar.', $updated->reported_issue);
        $this->assertSame('Discos delanteros rayados.', $updated->diagnosis);
        $this->assertSame('El conductor espera en el taller.', $updated->notes);
        $this->assertSame('2026-12-11 12:00:00', $updated->promised_at?->format('Y-m-d H:i:s'));
        $this->assertSame(WorkOrderStatus::Received, $updated->status);
        $this->assertSame($order->mileage_in, $updated->mileage_in);
        $this->assertSame($order->fleet_vehicle_id, $updated->fleet_vehicle_id);
        $this->assertSame($order->driver_id, $updated->driver_id);
    }

    public function test_update_is_allowed_on_a_completed_order(): void
    {
        $order = WorkOrder::factory()->completed()->create();

        $updated = $this->service->update($order->id, ['notes' => 'Se lavó el vehículo.']);

        $this->assertSame('Se lavó el vehículo.', $updated->notes);
    }

    #[DataProvider('finalStatuses')]
    public function test_update_is_rejected_on_a_final_order(WorkOrderStatus $status): void
    {
        $order = WorkOrder::factory()->create(['status' => $status, 'notes' => null]);

        try {
            $this->service->update($order->id, ['notes' => 'Tarde.']);
            $this->fail('Se esperaba WorkOrderClosedException.');
        } catch (WorkOrderClosedException $e) {
            $this->assertSame(409, $e->status());
        }

        $this->assertNull($order->fresh()->notes);
    }

    // --- Líneas ------------------------------------------------------------

    #[DataProvider('openStatuses')]
    public function test_items_can_be_added_updated_and_removed_while_open(WorkOrderStatus $status): void
    {
        $order = WorkOrder::factory()->create(['status' => $status]);

        $item = $this->service->addItem($order->id, [
            'type' => WorkOrderItemType::Part,
            'description' => 'Pastillas de freno',
            'quantity' => '2',
            'unit_price' => '35.50',
            'work_order_id' => 999_999,
        ], $this->userId);
        $this->assertSame($order->id, $item->work_order_id);

        $this->service->updateItem($order->id, $item->id, ['quantity' => '1', 'unit_price' => '40'], $this->userId);
        $this->assertSame('1.00', $item->fresh()->quantity);
        $this->assertSame('40.00', $item->fresh()->unit_price);

        $this->service->removeItem($order->id, $item->id, $this->userId);
        $this->assertDatabaseCount('work_order_items', 0);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lockedStates(): iterable
    {
        yield 'terminada' => ['completed'];
        yield 'entregada' => ['delivered'];
        yield 'cancelada' => ['cancelled'];
    }

    #[DataProvider('lockedStates')]
    public function test_items_are_locked_once_the_order_is_no_longer_open(string $state): void
    {
        $order = $this->orderIn($state);
        $item = WorkOrderItem::factory()->for($order)->create()->fresh();

        $attempts = [
            'agregar' => fn () => $this->service->addItem($order->id, [
                'type' => WorkOrderItemType::Labor,
                'description' => 'Revisión',
                'quantity' => 1,
                'unit_price' => 1,
            ], $this->userId),
            'editar' => fn () => $this->service->updateItem($order->id, $item->id, ['quantity' => 3], $this->userId),
            'quitar' => fn () => $this->service->removeItem($order->id, $item->id, $this->userId),
        ];

        foreach ($attempts as $name => $attempt) {
            try {
                $attempt();
                $this->fail("Se esperaba WorkOrderItemsLockedException al {$name}.");
            } catch (WorkOrderItemsLockedException $e) {
                $this->assertSame(409, $e->status());
            }
        }

        $this->assertSame($item->getAttributes(), $item->fresh()->getAttributes());
        $this->assertDatabaseCount('work_order_items', 1);
    }

    public function test_an_item_of_another_order_is_not_found(): void
    {
        $order = WorkOrder::factory()->create();
        $foreign = WorkOrderItem::factory()->create();

        $this->expectException(WorkOrderItemNotFoundException::class);

        $this->service->updateItem($order->id, $foreign->id, ['quantity' => 5], $this->userId);
    }

    public function test_removing_a_missing_item_fails(): void
    {
        $order = WorkOrder::factory()->create();

        $this->expectException(WorkOrderItemNotFoundException::class);

        $this->service->removeItem($order->id, 999_999, $this->userId);
    }

    public function test_item_changes_on_a_missing_order_fail(): void
    {
        $this->expectException(WorkOrderNotFoundException::class);

        $this->service->addItem(999_999, ['type' => WorkOrderItemType::Labor, 'description' => 'x', 'quantity' => 1, 'unit_price' => 1], $this->userId);
    }

    // --- Ayudantes ---------------------------------------------------------

    /**
     * @return iterable<string, array{WorkOrderStatus}>
     */
    public static function openStatuses(): iterable
    {
        yield 'recibida' => [WorkOrderStatus::Received];
        yield 'en proceso' => [WorkOrderStatus::InProgress];
    }

    /**
     * @return iterable<string, array{WorkOrderStatus}>
     */
    public static function finalStatuses(): iterable
    {
        yield 'entregada' => [WorkOrderStatus::Delivered];
        yield 'cancelada' => [WorkOrderStatus::Cancelled];
    }

    /** Orden en un estado de la factory: received, inProgress, completed, delivered o cancelled. */
    private function orderIn(string $state): WorkOrder
    {
        $factory = WorkOrder::factory();

        return ($state === 'received' ? $factory : $factory->{$state}())->create();
    }

    private function createFor(FleetVehicle $vehicle, ?int $mileage = null): WorkOrder
    {
        return $this->service->create([
            'fleet_vehicle_id' => $vehicle->id,
            'mileage_in' => $mileage ?? $this->service->lastKnownMileage($vehicle->id, $vehicle->odometer) ?? 0,
            'reported_issue' => 'Revisión general.',
        ], User::factory()->create()->id);
    }
}
