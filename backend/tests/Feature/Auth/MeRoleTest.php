<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /api/auth/me dice el rol y lo que el usuario puede hacer (Issue #52).
 */
class MeRoleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function rolePermissions(): array
    {
        return [
            'recepción' => ['reception', 'Recepción', [
                'clients.view',
                'vehicles.view',
                'work_orders.view',
                'products.view',
                'clients.manage',
                'vehicles.manage',
                'work_orders.manage',
                'work_orders.diagnose',
                'work_orders.progress',
                'work_orders.close',
                'work_orders.items',
            ]],
            'mecánico' => ['mechanic', 'Mecánico', ['vehicles.view', 'work_orders.view', 'work_orders.diagnose', 'work_orders.progress']],
            'encargado de inventario' => ['inventory_manager', 'Encargado de inventario', ['products.view', 'fuel.view', 'products.manage', 'stock.manage', 'fuel.stock', 'fuel.costs']],
            'despachador de combustible' => ['fuel_dispatcher', 'Despachador de combustible', ['fuel.view', 'fuel.dispatch', 'fuel.stock']],
        ];
    }

    /**
     * @param  list<string>  $permissions
     */
    #[DataProvider('rolePermissions')]
    public function test_me_returns_the_role_and_its_permissions(string $role, string $label, array $permissions): void
    {
        Sanctum::actingAs(User::factory()->role(Role::from($role))->create());

        $response = $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role', $role)
            ->assertJsonPath('data.role_label', $label);

        $this->assertSame($permissions, $response->json('data.permissions'));
    }
}
