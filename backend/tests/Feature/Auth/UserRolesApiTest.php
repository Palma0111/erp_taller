<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Roles que el administrador puede asignar, con su nombre y lo que hacen
 * (Issue #56). La interfaz los muestra sin repetir la matriz.
 */
class UserRolesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_every_role_with_its_label_and_description(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/users/roles')->assertOk();

        $this->assertSame(Role::values(), array_column($response->json('data'), 'value'));
        $response
            ->assertJsonPath('data.2.label', 'Mecánico')
            ->assertJsonPath('data.2.description', 'Diagnostica las órdenes y las inicia y termina.');
        foreach ($response->json('data') as $role) {
            $this->assertNotSame('', $role['label']);
            $this->assertNotSame('', $role['description']);
        }
    }

    /**
     * @return array<string, array{Role}>
     */
    public static function nonAdmins(): array
    {
        return [
            'recepción' => [Role::Reception],
            'mecánico' => [Role::Mechanic],
            'inventario' => [Role::InventoryManager],
            'despachador' => [Role::FuelDispatcher],
        ];
    }

    #[DataProvider('nonAdmins')]
    public function test_other_roles_cannot_list_roles(Role $role): void
    {
        Sanctum::actingAs(User::factory()->role($role)->create());

        $this->getJson('/api/users/roles')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }
}
