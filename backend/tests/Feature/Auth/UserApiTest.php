<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Gestión de usuarios por la API (Issue #53).
 */
class UserApiTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'clave-segura-1';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Admin Principal', 'email' => 'admin@taller.test']);
        Sanctum::actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private static function newUser(array $override = []): array
    {
        return [
            'name' => 'Luis Pérez',
            'email' => 'luis@taller.test',
            'role' => 'reception',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            ...$override,
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private static function userData(User $user, array $override = []): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'is_active' => $user->is_active,
            ...$override,
        ];
    }

    private function addSession(string $id, int $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => null,
            'user_agent' => null,
            'payload' => '',
            'last_activity' => time(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function sessionIds(): array
    {
        return DB::table('sessions')->orderBy('id')->pluck('id')->all();
    }

    // --- GET /api/users ---------------------------------------------------

    public function test_index_lists_active_users_by_name_without_secrets(): void
    {
        User::factory()->mechanic()->create(['name' => 'Beto Ruiz']);
        User::factory()->inactive()->create(['name' => 'Carla Inactiva']);

        $response = $this->getJson('/api/users')->assertOk();

        $this->assertSame(['Admin Principal', 'Beto Ruiz'], $response->json('data.*.name'));
        $response->assertJsonPath('data.1.role', 'mechanic')
            ->assertJsonPath('data.1.role_label', 'Mecánico')
            ->assertJsonPath('data.1.is_active', true)
            ->assertJsonPath('meta.total', 2);
        $this->assertSame(
            ['id', 'name', 'email', 'role', 'role_label', 'is_active', 'is_root', 'created_at', 'updated_at'],
            array_keys($response->json('data.0')),
        );
    }

    public function test_index_can_include_inactive_users(): void
    {
        User::factory()->inactive()->create(['name' => 'Carla Inactiva']);

        $this->getJson('/api/users?include_inactive=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.1.is_active', false);
    }

    public function test_index_searches_by_name_or_email(): void
    {
        User::factory()->create(['name' => 'Beto Ruiz', 'email' => 'beto@taller.test']);
        User::factory()->create(['name' => 'Carla Soto', 'email' => 'recepcion@taller.test']);

        $this->assertSame(['Beto Ruiz'], $this->getJson('/api/users?search=beto')->json('data.*.name'));
        $this->assertSame(['Carla Soto'], $this->getJson('/api/users?search=RECEPCION')->json('data.*.name'));
        $this->assertSame([], $this->getJson('/api/users?search=100%25')->json('data'));
    }

    public function test_index_rejects_invalid_filters(): void
    {
        $this->getJson('/api/users?include_inactive=quizas')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'include_inactive');
    }

    // --- POST /api/users --------------------------------------------------

    public function test_store_creates_an_active_user_with_a_hashed_password(): void
    {
        $response = $this->postJson('/api/users', self::newUser(['email' => '  Luis@Taller.TEST ']))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Luis Pérez')
            ->assertJsonPath('data.email', 'luis@taller.test')
            ->assertJsonPath('data.role', 'reception')
            ->assertJsonPath('data.role_label', 'Recepción')
            ->assertJsonPath('data.is_active', true);

        $this->assertArrayNotHasKey('password', $response->json('data'));
        $user = User::query()->findOrFail($response->json('data.id'));
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
    }

    public function test_store_rejects_a_taken_email_on_its_field(): void
    {
        $this->postJson('/api/users', self::newUser(['email' => 'ADMIN@taller.test']))
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'USER_EMAIL_TAKEN',
                    'message' => 'Ya existe un usuario con el correo admin@taller.test.',
                    'details' => [['field' => 'email', 'message' => 'Ya existe un usuario con el correo admin@taller.test.']],
                ],
            ]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidNewUsers(): array
    {
        return [
            'sin nombre' => [['name' => ''], 'name'],
            'nombre largo' => [['name' => str_repeat('a', 151)], 'name'],
            'sin correo' => [['email' => ''], 'email'],
            'correo inválido' => [['email' => 'luis@'], 'email'],
            'sin rol' => [['role' => ''], 'role'],
            'rol desconocido' => [['role' => 'jefe'], 'role'],
            'sin contraseña' => [['password' => '', 'password_confirmation' => ''], 'password'],
            'contraseña corta' => [['password' => 'corta', 'password_confirmation' => 'corta'], 'password'],
            'confirmación distinta' => [['password_confirmation' => 'otra-clave-1'], 'password'],
        ];
    }

    /**
     * @param  array<string, mixed>  $override
     */
    #[DataProvider('invalidNewUsers')]
    public function test_store_validates_the_payload(array $override, string $field): void
    {
        $this->postJson('/api/users', self::newUser($override))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', $field);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_validation_messages_are_in_spanish(): void
    {
        $this->postJson('/api/users', self::newUser(['password_confirmation' => 'otra-clave-1']))
            ->assertJsonPath('error.details.0.message', 'La confirmación de contraseña no coincide.');

        $this->postJson('/api/users', self::newUser(['role' => 'jefe']))
            ->assertJsonPath('error.details.0.message', 'El valor del campo rol no es válido.');
    }

    // --- GET /api/users/{id} ----------------------------------------------

    public function test_show_returns_the_user(): void
    {
        $user = User::factory()->inventoryManager()->create();

        $this->getJson("/api/users/{$user->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.role_label', 'Encargado de inventario');
    }

    public function test_show_returns_404_for_a_missing_user(): void
    {
        $this->getJson('/api/users/999999')
            ->assertNotFound()
            ->assertExactJson(['error' => ['code' => 'USER_NOT_FOUND', 'message' => 'Usuario no encontrado.', 'details' => []]]);
    }

    public function test_users_are_never_deleted(): void
    {
        $user = User::factory()->create();

        $this->deleteJson("/api/users/{$user->id}")->assertStatus(405);
        $this->assertModelExists($user);
    }

    // --- PUT /api/users/{id} ----------------------------------------------

    public function test_update_replaces_name_email_role_and_status(): void
    {
        $user = User::factory()->reception()->create();

        $this->putJson("/api/users/{$user->id}", [
            'name' => 'Beto Ruiz',
            'email' => ' Beto@Taller.test',
            'role' => 'mechanic',
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Beto Ruiz')
            ->assertJsonPath('data.email', 'beto@taller.test')
            ->assertJsonPath('data.role', 'mechanic')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_update_keeps_the_own_email_and_rejects_another_users(): void
    {
        $user = User::factory()->create(['email' => 'beto@taller.test']);

        $this->putJson("/api/users/{$user->id}", self::userData($user))->assertOk();
        $this->putJson("/api/users/{$user->id}", self::userData($user, ['email' => 'admin@taller.test']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'USER_EMAIL_TAKEN');
    }

    public function test_update_requires_every_field(): void
    {
        $user = User::factory()->create();

        foreach (['name', 'email', 'role', 'is_active'] as $field) {
            $data = self::userData($user);
            unset($data[$field]);

            $this->putJson("/api/users/{$user->id}", $data)
                ->assertUnprocessable()
                ->assertJsonPath('error.details.0.field', $field);
        }
    }

    public function test_update_ignores_a_password_in_the_payload(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->putJson("/api/users/{$user->id}", self::userData($user, ['password' => 'otra-clave-1']))->assertOk();

        $this->assertTrue(Hash::check(self::PASSWORD, $user->refresh()->password));
    }

    public function test_update_returns_404_for_a_missing_user(): void
    {
        $this->putJson('/api/users/999999', self::userData($this->admin))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'USER_NOT_FOUND');
    }

    public function test_admin_cannot_change_the_own_role(): void
    {
        $this->putJson("/api/users/{$this->admin->id}", self::userData($this->admin, ['role' => 'reception']))
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'OWN_ACCESS_LOCKED',
                    'message' => 'No puedes cambiar tu propio rol.',
                    'details' => [['field' => 'role', 'message' => 'No puedes cambiar tu propio rol.']],
                ],
            ]);

        $this->assertSame(Role::Admin, $this->admin->refresh()->role);
    }

    public function test_admin_cannot_deactivate_the_own_account(): void
    {
        $this->putJson("/api/users/{$this->admin->id}", self::userData($this->admin, ['is_active' => false]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'OWN_ACCESS_LOCKED')
            ->assertJsonPath('error.details.0.field', 'is_active')
            ->assertJsonPath('error.message', 'No puedes desactivar tu propia cuenta.');

        $this->assertTrue($this->admin->refresh()->is_active);
    }

    public function test_admin_can_edit_the_own_name_and_email(): void
    {
        $this->putJson("/api/users/{$this->admin->id}", self::userData($this->admin, ['name' => 'Ana Admin', 'email' => 'ana@taller.test']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana Admin')
            ->assertJsonPath('data.email', 'ana@taller.test');
    }

    public function test_admin_can_demote_or_deactivate_another_admin(): void
    {
        $other = User::factory()->create();
        $third = User::factory()->create();

        $this->putJson("/api/users/{$other->id}", self::userData($other, ['role' => 'reception']))->assertOk();
        $this->putJson("/api/users/{$third->id}", self::userData($third, ['is_active' => false]))->assertOk();
    }

    public function test_deactivating_a_user_closes_only_that_users_sessions(): void
    {
        $user = User::factory()->reception()->create();
        $this->addSession('sesion-del-usuario-1', $user->id);
        $this->addSession('sesion-del-usuario-2', $user->id);
        $this->addSession('sesion-del-admin', $this->admin->id);

        $this->putJson("/api/users/{$user->id}", self::userData($user, ['is_active' => false]))->assertOk();

        $this->assertSame(['sesion-del-admin'], $this->sessionIds());
    }

    public function test_editing_an_active_user_keeps_the_sessions(): void
    {
        $user = User::factory()->reception()->create();
        $this->addSession('sesion-del-usuario', $user->id);

        $this->putJson("/api/users/{$user->id}", self::userData($user, ['name' => 'Otro Nombre']))->assertOk();

        $this->assertSame(['sesion-del-usuario'], $this->sessionIds());
    }

    public function test_reactivated_user_can_log_in_again(): void
    {
        $user = User::factory()->inactive()->create(['email' => 'beto@taller.test', 'password' => self::PASSWORD]);

        $this->putJson("/api/users/{$user->id}", self::userData($user, ['is_active' => true]))->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withHeader('Origin', 'http://localhost:5173')
            ->postJson('/api/auth/login', ['email' => 'beto@taller.test', 'password' => self::PASSWORD])
            ->assertOk();
    }

    // --- PUT /api/users/{id}/password -------------------------------------

    public function test_set_password_replaces_it_and_closes_the_users_sessions(): void
    {
        $user = User::factory()->mechanic()->create(['password' => 'clave-vieja-1']);
        $this->addSession('sesion-del-usuario', $user->id);
        $this->addSession('sesion-del-admin', $this->admin->id);

        $this->putJson("/api/users/{$user->id}/password", [
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);

        $this->assertTrue(Hash::check(self::PASSWORD, $user->refresh()->password));
        $this->assertSame(['sesion-del-admin'], $this->sessionIds());
    }

    public function test_set_password_validates_the_new_password(): void
    {
        $user = User::factory()->create();

        $this->putJson("/api/users/{$user->id}/password", ['password' => 'corta', 'password_confirmation' => 'corta'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'password')
            ->assertJsonPath('error.details.0.message', 'El campo contraseña debe tener al menos 8 caracteres.');

        $this->putJson("/api/users/{$user->id}/password", ['password' => self::PASSWORD, 'password_confirmation' => 'otra'])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'password');
    }

    public function test_admin_sets_the_own_password_in_my_account(): void
    {
        $this->putJson("/api/users/{$this->admin->id}/password", [
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])
            ->assertConflict()
            ->assertExactJson([
                'error' => [
                    'code' => 'USE_ACCOUNT_PASSWORD',
                    'message' => 'Para cambiar tu contraseña usa Mi cuenta.',
                    'details' => [],
                ],
            ]);
    }

    public function test_set_password_returns_404_for_a_missing_user(): void
    {
        $this->putJson('/api/users/999999/password', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'USER_NOT_FOUND');
    }

    // --- Permisos -----------------------------------------------------------

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function routesByRole(): iterable
    {
        $routes = [
            'listar' => ['GET', '/api/users'],
            'crear' => ['POST', '/api/users'],
            'ver' => ['GET', '/api/users/%d'],
            'editar' => ['PUT', '/api/users/%d'],
            'contraseña' => ['PUT', '/api/users/%d/password'],
        ];

        foreach ($routes as $action => [$method, $uri]) {
            foreach (['reception', 'mechanic', 'inventory_manager', 'fuel_dispatcher'] as $role) {
                yield "{$action} · {$role}" => [$role, $method, $uri];
            }
        }
    }

    #[DataProvider('routesByRole')]
    public function test_only_the_administrator_manages_users(string $role, string $method, string $uri): void
    {
        $user = User::factory()->role(Role::from($role))->create();
        Sanctum::actingAs($user);

        $this->json($method, sprintf($uri, $this->admin->id), [])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }
}
