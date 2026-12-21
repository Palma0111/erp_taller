<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Http\Middleware\ApplySimulatedRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Cuenta root: todo lo del administrador, y simular otro rol desde su sesión.
 */
class SimulatedRoleTest extends TestCase
{
    use RefreshDatabase;

    private User $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = User::factory()->root()->create(['password' => 'clave-segura-1']);
        // Con el origen del frontend, Sanctum inicia la sesión.
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_root_has_every_permission_of_the_administrator(): void
    {
        $response = $this->actingAs($this->root)->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role_label', 'Root')
            ->assertJsonPath('data.simulation.active', false);

        $this->assertSame(
            ['admin', 'reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher'],
            array_column($response->json('data.simulation.roles'), 'value'),
        );
    }

    public function test_the_api_enforces_the_simulated_role_until_it_ends(): void
    {
        $this->actingAs($this->root);

        $this->putJson('/api/auth/simulated-role', ['role' => 'mechanic'])
            ->assertOk()
            ->assertJsonPath('data.role', 'mechanic')
            ->assertJsonPath('data.role_label', 'Mecánico')
            ->assertJsonPath('data.permissions', ['fleet.view', 'work_orders.view', 'work_orders.diagnose', 'work_orders.progress'])
            ->assertJsonPath('data.simulation.active', true)
            ->assertJsonPath('data.simulation.own_role_label', 'Root');

        // Petición nueva: el usuario se vuelve a leer y solo queda la sesión.
        $this->actingAs($this->root->fresh());
        $this->getJson('/api/auth/me')->assertJsonPath('data.role', 'mechanic');
        $this->getJson('/api/users')->assertForbidden();
        $this->postJson('/api/work-orders', [])->assertForbidden();
        $this->getJson('/api/products')->assertForbidden();
        $this->getJson('/api/work-orders')->assertOk();

        // Se cambia de un rol simulado a otro sin pasar por el propio.
        $this->putJson('/api/auth/simulated-role', ['role' => 'reception'])->assertOk();
        $this->postJson('/api/work-orders', [])->assertUnprocessable();

        $this->deleteJson('/api/auth/simulated-role')
            ->assertOk()
            ->assertJsonPath('data.role_label', 'Root')
            ->assertJsonPath('data.simulation.active', false);
        $this->actingAs($this->root->fresh());
        $this->getJson('/api/users')->assertOk();

        $this->assertSame(Role::Admin, $this->root->fresh()->role);
    }

    /**
     * @return iterable<string, array{Role}>
     */
    public static function roles(): iterable
    {
        foreach (Role::cases() as $role) {
            yield $role->value => [$role];
        }
    }

    #[DataProvider('roles')]
    public function test_nobody_else_can_simulate(Role $role): void
    {
        $this->actingAs(User::factory()->role($role)->create());

        $this->putJson('/api/auth/simulated-role', ['role' => 'admin'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');

        // Ni con un rol que hubiera quedado en la sesión.
        $this->withSession([ApplySimulatedRole::SESSION_KEY => 'admin'])
            ->getJson('/api/auth/me')
            ->assertJsonPath('data.role', $role->value)
            ->assertJsonMissingPath('data.simulation');
    }

    public function test_rejects_unknown_roles(): void
    {
        $this->actingAs($this->root);

        foreach (['jefe', 'it', 'root', null] as $role) {
            $this->putJson('/api/auth/simulated-role', ['role' => $role])
                ->assertUnprocessable()
                ->assertJsonPath('error.details.0.field', 'role');
        }
    }

    public function test_login_starts_with_the_own_role(): void
    {
        $this->withSession([ApplySimulatedRole::SESSION_KEY => 'mechanic'])
            ->postJson('/api/auth/login', ['email' => $this->root->email, 'password' => 'clave-segura-1'])
            ->assertOk()
            ->assertJsonPath('data.role_label', 'Root')
            ->assertSessionMissing(ApplySimulatedRole::SESSION_KEY);
    }
}
