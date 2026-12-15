<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * El rol de users:create va en --role (Issue #52).
 */
class CreateUserRoleOptionTest extends TestCase
{
    use RefreshDatabase;

    private function createUser(string ...$options): PendingCommand
    {
        $arguments = [];
        foreach ($options as $option) {
            [$name, $value] = explode('=', $option, 2);
            $arguments[$name] = $value;
        }

        return $this->artisan('users:create', $arguments)
            ->expectsQuestion('Nombre', 'Luis Pérez')
            ->expectsQuestion('Correo electrónico', 'luis@taller.test')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura-1')
            ->expectsQuestion('Repite la contraseña', 'clave-segura-1');
    }

    public function test_without_role_creates_an_active_administrator(): void
    {
        $this->createUser()->expectsOutput('Rol: Administrador.')->assertSuccessful();

        $user = User::query()->sole();
        $this->assertSame(Role::Admin, $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_creates_the_user_with_the_given_role(): void
    {
        $this->createUser('--role=inventory_manager')->expectsOutput('Rol: Encargado de inventario.')->assertSuccessful();

        $this->assertSame(Role::InventoryManager, User::query()->sole()->role);
    }

    public function test_creates_a_fuel_dispatcher(): void
    {
        $this->createUser('--role=fuel_dispatcher')->expectsOutput('Rol: Despachador de combustible.')->assertSuccessful();

        $this->assertSame(Role::FuelDispatcher, User::query()->sole()->role);
    }

    public function test_rejects_an_unknown_role_before_asking_anything(): void
    {
        $this->artisan('users:create', ['--role' => 'jefe'])
            ->expectsOutput('El rol no es válido. Usa uno de estos: admin, reception, mechanic, inventory_manager, fuel_dispatcher.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }
}
