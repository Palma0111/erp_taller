<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * La cuenta root es una sola, se crea desde la terminal, se ve en el listado
 * y nadie la modifica desde la gestión de usuarios.
 */
class RootAccountTest extends TestCase
{
    use RefreshDatabase;

    private function createRoot(): int
    {
        return $this->artisan('users:create-root')
            ->expectsQuestion('Nombre', 'Soporte')
            ->expectsQuestion('Correo electrónico', 'root@taller.test')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura-1')
            ->expectsQuestion('Repite la contraseña', 'clave-segura-1')
            ->run();
    }

    public function test_the_command_creates_only_one_root(): void
    {
        $this->assertSame(0, $this->createRoot());

        $root = User::query()->sole();
        $this->assertTrue($root->is_root);
        $this->assertSame(Role::Admin, $root->role);

        $this->artisan('users:create-root')
            ->expectsQuestion('Nombre', 'Otro')
            ->expectsQuestion('Correo electrónico', 'otro@taller.test')
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura-1')
            ->expectsQuestion('Repite la contraseña', 'clave-segura-1')
            ->expectsOutput('Ya existe una cuenta root. Para cambiar su contraseña usa users:root-password.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }

    public function test_the_command_resets_the_root_password(): void
    {
        $root = User::factory()->root()->create();

        $this->artisan('users:root-password')
            ->expectsQuestion('Contraseña nueva (mínimo 8 caracteres)', 'clave-nueva-22')
            ->expectsQuestion('Repite la contraseña', 'clave-nueva-22')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('clave-nueva-22', $root->fresh()->password));
    }

    public function test_resetting_the_password_without_root_fails(): void
    {
        $this->artisan('users:root-password')
            ->expectsQuestion('Contraseña nueva (mínimo 8 caracteres)', 'clave-nueva-22')
            ->expectsQuestion('Repite la contraseña', 'clave-nueva-22')
            ->expectsOutput('Todavía no hay cuenta root. Créala con users:create-root.')
            ->assertFailed();
    }

    public function test_an_administrator_sees_root_but_cannot_modify_it(): void
    {
        $root = User::factory()->root()->create(['name' => 'Soporte', 'password' => 'clave-segura-1']);
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/users?search=Soporte')
            ->assertOk()
            ->assertJsonPath('data.0.is_root', true)
            ->assertJsonPath('data.0.role_label', 'Root');

        $this->putJson("/api/users/{$root->id}", ['name' => 'Otro', 'email' => 'otro@taller.test', 'role' => 'mechanic', 'is_active' => false])
            ->assertConflict()
            ->assertJsonPath('error.code', 'ROOT_LOCKED');
        $this->putJson("/api/users/{$root->id}/password", ['password' => 'clave-nueva-22', 'password_confirmation' => 'clave-nueva-22'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'ROOT_LOCKED');

        $root->refresh();
        $this->assertSame('Soporte', $root->name);
        $this->assertTrue($root->is_active);
        $this->assertTrue(Hash::check('clave-segura-1', $root->password));
    }

    public function test_the_api_never_assigns_root(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $data = ['name' => 'Luis', 'email' => 'luis@taller.test', 'role' => 'admin', 'is_active' => true, 'is_root' => true];

        $id = $this->postJson('/api/users', [...$data, 'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1'])
            ->assertCreated()
            ->assertJsonPath('data.is_root', false)
            ->json('data.id');
        $this->putJson("/api/users/{$id}", $data)->assertOk()->assertJsonPath('data.is_root', false);

        $this->assertDatabaseMissing('users', ['is_root' => true]);
    }
}
