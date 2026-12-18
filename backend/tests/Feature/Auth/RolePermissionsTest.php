<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Matriz de permisos por la API (Issue #52).
 *
 * El permiso se revisa antes que los datos: con un cuerpo vacío, un rol
 * permitido recibe 422 (validación) y uno sin permiso, 403. Con un id que no
 * existe, el permitido recibe 404. La matriz esperada se escribe aquí a mano,
 * sin leer Role::permissions(), para que la prueba la compruebe.
 */
class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    private const MISSING_ID = 999_999;

    private const ADMIN = 'admin';

    private const RECEPTION = 'reception';

    private const MECHANIC = 'mechanic';

    private const INVENTORY = 'inventory_manager';

    private const FUEL = 'fuel_dispatcher';

    /**
     * Acción => [método, ruta, estado del permitido, roles permitidos, cuerpo].
     *
     * @return array<string, array{string, string, int, list<string>, array<string, mixed>}>
     */
    private static function actions(): array
    {
        $id = self::MISSING_ID;
        $desk = [self::ADMIN, self::RECEPTION];
        $workshop = [self::ADMIN, self::RECEPTION, self::MECHANIC];
        $stock = [self::ADMIN, self::INVENTORY];

        return [
            'crear cliente' => ['POST', '/api/clients', 422, $desk, []],
            'editar cliente' => ['PUT', "/api/clients/{$id}", 422, $desk, []],
            'dar de baja cliente' => ['DELETE', "/api/clients/{$id}", 404, $desk, []],
            'crear vehículo' => ['POST', '/api/vehicles', 422, $desk, []],
            'editar vehículo' => ['PUT', "/api/vehicles/{$id}", 422, $desk, []],
            'dar de baja vehículo' => ['DELETE', "/api/vehicles/{$id}", 404, $desk, []],
            'abrir orden' => ['POST', '/api/work-orders', 422, $desk, []],
            'editar orden' => ['PUT', "/api/work-orders/{$id}", 422, $workshop, []],
            'iniciar orden' => ['POST', "/api/work-orders/{$id}/status", 404, $workshop, ['status' => 'in_progress']],
            'terminar orden' => ['POST', "/api/work-orders/{$id}/status", 404, $workshop, ['status' => 'completed']],
            'entregar orden' => ['POST', "/api/work-orders/{$id}/status", 404, $desk, ['status' => 'delivered']],
            'cancelar orden' => ['POST', "/api/work-orders/{$id}/status", 404, $desk, ['status' => 'cancelled']],
            'agregar línea' => ['POST', "/api/work-orders/{$id}/items", 422, $desk, []],
            'editar línea' => ['PUT', "/api/work-orders/{$id}/items/{$id}", 422, $desk, []],
            'quitar línea' => ['DELETE', "/api/work-orders/{$id}/items/{$id}", 404, $desk, []],
            'crear producto' => ['POST', '/api/products', 422, $stock, []],
            'editar producto' => ['PUT', "/api/products/{$id}", 422, $stock, []],
            'registrar entrada' => ['POST', "/api/products/{$id}/entries", 422, $stock, []],
            'ajustar por conteo' => ['POST', "/api/products/{$id}/adjustments", 422, $stock, []],
        ];
    }

    /**
     * @return iterable<string, array{string, string, string, int, bool, array<string, mixed>}>
     */
    public static function actionByRole(): iterable
    {
        foreach (self::actions() as $action => [$method, $uri, $allowedStatus, $roles, $body]) {
            foreach ([self::ADMIN, self::RECEPTION, self::MECHANIC, self::INVENTORY, self::FUEL] as $role) {
                yield "{$action} · {$role}" => [$role, $method, $uri, $allowedStatus, in_array($role, $roles, true), $body];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('actionByRole')]
    public function test_each_role_can_only_do_what_the_matrix_allows(
        string $role,
        string $method,
        string $uri,
        int $allowedStatus,
        bool $allowed,
        array $body,
    ): void {
        Sanctum::actingAs(User::factory()->role(Role::from($role))->create());

        $response = $this->json($method, $uri, $body);

        if ($allowed) {
            $response->assertStatus($allowedStatus);
        } else {
            $response->assertForbidden()->assertExactJson([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => 'No tienes permiso para realizar esta acción.',
                    'details' => [],
                ],
            ]);
        }
    }

    /**
     * Ruta de consulta => roles que la ven. Con un id que no existe, el
     * permitido recibe 404.
     *
     * @return array<string, list<string>>
     */
    private static function reads(): array
    {
        $id = self::MISSING_ID;
        $desk = [self::ADMIN, self::RECEPTION];
        $workshop = [...$desk, self::MECHANIC];
        $stock = [...$desk, self::INVENTORY];
        $fuel = [self::ADMIN, self::INVENTORY, self::FUEL];
        $period = '?from=2026-12-01&to=2026-12-10';

        return [
            '/api/clients' => $desk,
            "/api/clients/{$id}" => $desk,
            '/api/vehicles' => $workshop,
            "/api/vehicles/{$id}" => $workshop,
            '/api/vehicles/search?plate=P000000' => $workshop,
            '/api/work-orders' => $workshop,
            "/api/work-orders/{$id}" => $workshop,
            '/api/products' => $stock,
            "/api/products/{$id}" => $stock,
            "/api/products/{$id}/movements" => $stock,
            '/api/fleet/vehicles' => $fuel,
            "/api/fleet/vehicles/{$id}" => $fuel,
            '/api/fleet/drivers' => $fuel,
            '/api/fleet/sync-runs' => $fuel,
            '/api/fuel/tanks' => $fuel,
            "/api/fuel/tanks/{$id}" => $fuel,
            "/api/fuel/tanks/{$id}/movements" => $fuel,
            '/api/fuel/dispatches' => $fuel,
            "/api/fuel/dispatches/{$id}" => $fuel,
            "/api/fuel/reports/consumption{$period}" => $fuel,
            "/api/fuel/reports/efficiency{$period}" => $fuel,
            "/api/fuel/reports/reconciliation{$period}" => $fuel,
        ];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function roles(): iterable
    {
        foreach (Role::cases() as $role) {
            yield $role->value => [$role->value];
        }
    }

    #[DataProvider('roles')]
    public function test_each_role_can_only_read_its_modules(string $role): void
    {
        Sanctum::actingAs(User::factory()->role(Role::from($role))->create());

        foreach (self::reads() as $uri => $roles) {
            $status = $this->getJson($uri)->status();

            if (in_array($role, $roles, true)) {
                $this->assertContains($status, [200, 404], "{$role} debe ver {$uri}");
            } else {
                $this->assertSame(403, $status, "{$role} no debe ver {$uri}");
            }
        }
    }
}
