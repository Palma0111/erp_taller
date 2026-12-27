<?php

namespace Tests\Feature\Database;

use App\Models\User;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\WorkOrderSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Fuel\UsesFleetMockFolder;
use Tests\TestCase;

/**
 * WorkOrderSeeder corre sobre la flota sincronizada y deja órdenes que
 * cumplen las reglas del módulo.
 */
class WorkOrderSeederTest extends TestCase
{
    use RefreshDatabase;
    use UsesFleetMockFolder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleetMockFolder();
    }

    protected function tearDown(): void
    {
        $this->tearDownFleetMockFolder();
        parent::tearDown();
    }

    public function test_without_users_it_skips_and_the_rest_still_seeds(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('fleet_vehicles', 15);
        $this->assertDatabaseCount('work_orders', 0);
    }

    public function test_it_seeds_orders_in_every_status_attributed_to_the_first_user(): void
    {
        $creator = $this->seedWithUser();

        $this->assertSame(
            collect(WorkOrderStatus::cases())->pluck('value')->sort()->values()->all(),
            WorkOrder::query()->distinct()->orderBy('status')->pluck('status')->map->value->all(),
        );
        $this->assertSame([$creator->id], WorkOrder::query()->distinct()->pluck('created_by')->all());
    }

    public function test_seeded_orders_follow_the_module_rules(): void
    {
        $this->seedWithUser();

        $orders = WorkOrder::query()->with(['vehicle', 'items'])->orderBy('id')->get();

        foreach ($orders->groupBy('fleet_vehicle_id') as $vehicleOrders) {
            $vehicle = $vehicleOrders->first()->vehicle;

            $this->assertTrue($vehicle->is_active, 'Solo vehículos activos');
            $this->assertLessThanOrEqual(1, $vehicleOrders->filter(fn (WorkOrder $o) => $o->status->isOpen())->count(), 'Una OT abierta por vehículo');
            $this->assertSame($vehicle->odometer ?? 50_000, $vehicleOrders->max('mileage_in'), 'La última visita deja el kilometraje del vehículo');
            $this->assertSame($vehicleOrders->pluck('mileage_in')->all(), $vehicleOrders->pluck('mileage_in')->sort()->values()->all(), 'El kilometraje crece con el tiempo');
        }

        foreach ($orders as $order) {
            $this->assertSame($order->vehicle->driver_id, $order->driver_id);

            $column = $order->status->timestampColumn();
            if ($column !== null) {
                $this->assertNotNull($order->{$column}, "{$order->folio()} sin {$column}");
            }

            $this->assertSame($order->status === WorkOrderStatus::Cancelled, $order->items->isEmpty());
        }
    }

    public function test_running_it_again_adds_nothing(): void
    {
        $this->seedWithUser();
        $count = WorkOrder::query()->count();

        $this->seed(WorkOrderSeeder::class);

        $this->assertDatabaseCount('work_orders', $count);
    }

    private function seedWithUser(): User
    {
        $creator = User::factory()->create();
        User::factory()->create();

        $this->seed(DatabaseSeeder::class);

        return $creator;
    }
}
