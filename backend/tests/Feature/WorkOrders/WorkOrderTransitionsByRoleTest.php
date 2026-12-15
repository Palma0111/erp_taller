<?php

namespace Tests\Feature\WorkOrders;

use App\Models\User;
use App\Modules\Auth\Enums\Permission;
use App\Modules\Auth\Enums\Role;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La orden dice a cada persona solo los cambios de estado que puede hacer,
 * para que la interfaz no muestre botones que la API rechazaría (Issue #55).
 */
class WorkOrderTransitionsByRoleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{Role, string, list<string>}>
     */
    public static function cases(): array
    {
        return [
            'admin, recibida' => [Role::Admin, 'received', ['in_progress', 'cancelled']],
            'admin, terminada' => [Role::Admin, 'completed', ['delivered']],
            'recepción, recibida' => [Role::Reception, 'received', ['in_progress', 'cancelled']],
            'recepción, terminada' => [Role::Reception, 'completed', ['delivered']],
            'mecánico, recibida' => [Role::Mechanic, 'received', ['in_progress']],
            'mecánico, en proceso' => [Role::Mechanic, 'in_progress', ['completed']],
            'mecánico, terminada' => [Role::Mechanic, 'completed', []],
            'inventario, recibida' => [Role::InventoryManager, 'received', []],
            'inventario, en proceso' => [Role::InventoryManager, 'in_progress', []],
            'despachador, recibida' => [Role::FuelDispatcher, 'received', []],
            'despachador, en proceso' => [Role::FuelDispatcher, 'in_progress', []],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('cases')]
    public function test_allowed_transitions_depend_on_the_role(Role $role, string $status, array $expected): void
    {
        $order = match ($status) {
            'received' => WorkOrder::factory()->create(),
            'in_progress' => WorkOrder::factory()->inProgress()->create(),
            'completed' => WorkOrder::factory()->completed()->create(),
        };
        Sanctum::actingAs(User::factory()->role($role)->create());

        $this->getJson("/api/work-orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.allowed_transitions', $expected);
    }

    public function test_the_response_of_a_status_change_is_also_filtered(): void
    {
        $order = WorkOrder::factory()->create();
        Sanctum::actingAs(User::factory()->role(Role::Mechanic)->create());

        $this->postJson("/api/work-orders/{$order->id}/status", ['status' => 'in_progress'])
            ->assertOk()
            ->assertJsonPath('data.allowed_transitions', ['completed']);
    }

    public function test_each_status_names_the_permission_to_move_there(): void
    {
        $this->assertSame(Permission::WorkOrdersProgress, WorkOrderStatus::InProgress->permissionToMoveHere());
        $this->assertSame(Permission::WorkOrdersProgress, WorkOrderStatus::Completed->permissionToMoveHere());
        $this->assertSame(Permission::WorkOrdersClose, WorkOrderStatus::Delivered->permissionToMoveHere());
        $this->assertSame(Permission::WorkOrdersClose, WorkOrderStatus::Cancelled->permissionToMoveHere());
        $this->assertSame(Permission::WorkOrdersManage, WorkOrderStatus::Received->permissionToMoveHere());
    }
}
