<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Modelos, enums y factories de órdenes de trabajo. Las reglas de negocio
 * (transiciones, una OT abierta por vehículo) se prueban en su servicio.
 */
class WorkOrderModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_uses_the_vehicle_driver_and_a_mileage_not_below_its_odometer(): void
    {
        $vehicle = FleetVehicle::factory()->create(['odometer' => 80_000, 'driver_id' => Driver::factory()->create()->id]);

        $order = WorkOrder::factory()->for($vehicle, 'vehicle')->create();

        $this->assertSame($vehicle->driver_id, $order->driver_id);
        $this->assertGreaterThanOrEqual(80_000, $order->mileage_in);
        $this->assertSame(WorkOrderStatus::Received, $order->status);
    }

    public function test_status_and_dates_are_cast(): void
    {
        $order = WorkOrder::factory()->delivered()->create()->fresh();

        $this->assertSame(WorkOrderStatus::Delivered, $order->status);
        $this->assertNotNull($order->promised_at);
        $this->assertNotNull($order->completed_at);
        $this->assertNotNull($order->delivered_at);
        $this->assertNull($order->cancelled_at);
        $this->assertDatabaseHas('work_orders', ['id' => $order->id, 'status' => 'delivered']);
    }

    public function test_folio_is_built_from_the_id(): void
    {
        $order = new WorkOrder;
        $order->id = 123;

        $this->assertSame('OT-000123', $order->folio());
    }

    public function test_relations_point_to_vehicle_driver_creator_and_items(): void
    {
        $user = User::factory()->create();
        $vehicle = FleetVehicle::factory()->create(['driver_id' => Driver::factory()->create()->id]);
        $order = WorkOrder::factory()->for($vehicle, 'vehicle')->for($user, 'creator')->create();
        $first = WorkOrderItem::factory()->labor()->for($order)->create();
        $second = WorkOrderItem::factory()->part()->for($order)->create();

        $this->assertTrue($order->vehicle->is($vehicle));
        $this->assertInstanceOf(Driver::class, $order->driver);
        $this->assertTrue($vehicle->workOrders->first()->is($order));
        $this->assertTrue($order->creator->is($user));
        $this->assertSame([$first->id, $second->id], $order->items->pluck('id')->all());
        $this->assertTrue($first->workOrder->is($order));
    }

    public function test_item_type_is_cast_and_amounts_keep_two_decimals(): void
    {
        $item = WorkOrderItem::factory()->part()->create([
            'quantity' => 1.5,
            'unit_price' => '12.30',
        ])->fresh();

        $this->assertSame(WorkOrderItemType::Part, $item->type);
        $this->assertSame('1.50', $item->quantity);
        $this->assertSame('12.30', $item->unit_price);
    }

    public function test_total_adds_the_rounded_subtotals(): void
    {
        $order = WorkOrder::factory()->create();
        // 1.25 × 19.99 = 24.9875 → 24.99; 3 × 0.10 = 0.30; 2.5 × 1.01 = 2.525 → 2.53.
        WorkOrderItem::factory()->labor()->for($order)->create(['quantity' => '1.25', 'unit_price' => '19.99']);
        WorkOrderItem::factory()->part()->for($order)->create(['quantity' => '3', 'unit_price' => '0.10']);
        WorkOrderItem::factory()->part()->for($order)->create(['quantity' => '2.50', 'unit_price' => '1.01']);

        $order = $order->fresh();

        $this->assertSame(['24.99', '0.30', '2.53'], $order->items->map->subtotal()->all());
        $this->assertSame('27.82', $order->total());
    }

    public function test_total_of_an_order_without_items_is_zero(): void
    {
        $this->assertSame('0.00', WorkOrder::factory()->create()->total());
    }

    public function test_enum_labels_are_in_spanish(): void
    {
        $this->assertSame('En proceso', WorkOrderStatus::InProgress->label());
        $this->assertSame('Repuesto', WorkOrderItemType::Part->label());
    }
}
