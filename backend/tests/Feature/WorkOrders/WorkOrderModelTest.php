<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Clients\Models\Client;
use App\Modules\Vehicles\Models\Vehicle;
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

    public function test_factory_uses_the_vehicle_owner_and_a_mileage_not_below_the_vehicle(): void
    {
        $vehicle = Vehicle::factory()->create(['mileage' => 80_000]);

        $order = WorkOrder::factory()->for($vehicle)->create();

        $this->assertSame($vehicle->client_id, $order->client_id);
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

    public function test_relations_point_to_vehicle_client_creator_and_items(): void
    {
        $user = User::factory()->create();
        $order = WorkOrder::factory()->for($user, 'creator')->create();
        $first = WorkOrderItem::factory()->labor()->for($order)->create();
        $second = WorkOrderItem::factory()->part()->for($order)->create();

        $this->assertInstanceOf(Vehicle::class, $order->vehicle);
        $this->assertInstanceOf(Client::class, $order->client);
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

    public function test_enum_labels_are_in_spanish(): void
    {
        $this->assertSame('En proceso', WorkOrderStatus::InProgress->label());
        $this->assertSame('Repuesto', WorkOrderItemType::Part->label());
    }
}
