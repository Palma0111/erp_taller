<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Permisos del combustible con los cinco roles (Issue #67).
 *
 * Las rutas del combustible llegan en las tareas siguientes, así que aquí se
 * revisan los Gates que esas rutas pedirán con ->can(). La matriz se escribe a
 * mano, sin leer Role::permissions(), para que la prueba la compruebe.
 */
class FuelPermissionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Permiso => roles que lo tienen.
     *
     * @var array<string, list<string>>
     */
    private const MATRIX = [
        'fuel.dispatch' => ['admin', 'fuel_dispatcher'],
        'fuel.stock' => ['admin', 'inventory_manager', 'fuel_dispatcher'],
        'fuel.manage' => ['admin'],
    ];

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function permissionByRole(): iterable
    {
        foreach (self::MATRIX as $permission => $roles) {
            foreach (['admin', 'reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher'] as $role) {
                yield "{$permission} · {$role}" => [$role, $permission, in_array($role, $roles, true)];
            }
        }
    }

    #[DataProvider('permissionByRole')]
    public function test_each_role_has_only_the_fuel_permissions_of_the_matrix(string $role, string $permission, bool $allowed): void
    {
        $user = User::factory()->role(Role::from($role))->create();

        $this->assertSame($allowed, Gate::forUser($user)->allows($permission));
    }

    public function test_an_inactive_dispatcher_keeps_the_role_but_cannot_use_the_api(): void
    {
        $user = User::factory()->fuelDispatcher()->inactive()->create();
        $this->actingAs($user);

        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
    }

    public function test_the_dispatcher_can_read_every_module(): void
    {
        $this->actingAs(User::factory()->fuelDispatcher()->create());

        foreach (['/api/dashboard', '/api/clients', '/api/vehicles', '/api/work-orders', '/api/products', '/api/settings/workshop'] as $uri) {
            $this->getJson($uri)->assertOk();
        }
    }
}
