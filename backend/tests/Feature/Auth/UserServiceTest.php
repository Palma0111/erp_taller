<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Exceptions\LastAdminException;
use App\Modules\Auth\Services\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Reglas de UserService que la API no alcanza en una sola petición
 * (Issue #53).
 */
class UserServiceTest extends TestCase
{
    use RefreshDatabase;

    private UserService $users;

    protected function setUp(): void
    {
        parent::setUp();

        $this->users = $this->app->make(UserService::class);
    }

    /**
     * Desde la API, quien edita es un administrador activo y no puede
     * quitarse el acceso, así que nunca deja cero administradores en una sola
     * petición. Dos administradores que se quitan el rol el uno al otro al
     * mismo tiempo sí podrían: el segundo cambio ve, con las filas
     * bloqueadas, que el primero ya pasó. Aquí se simula ese segundo cambio.
     */
    public function test_the_last_active_admin_cannot_be_demoted_or_deactivated(): void
    {
        $lastAdmin = User::factory()->create();
        $demotedMeanwhile = User::factory()->reception()->create();
        User::factory()->inactive()->create();

        foreach ([['role' => 'reception', 'is_active' => true, 'field' => 'role'], ['role' => 'admin', 'is_active' => false, 'field' => 'is_active']] as $change) {
            try {
                $this->users->update($lastAdmin->id, [
                    'name' => $lastAdmin->name,
                    'email' => $lastAdmin->email,
                    'role' => $change['role'],
                    'is_active' => $change['is_active'],
                ], $demotedMeanwhile);
                $this->fail('Se esperaba LastAdminException.');
            } catch (LastAdminException $e) {
                $this->assertSame($change['field'], $e->field);
                $this->assertSame('LAST_ADMIN', $e->errorCode());
                $this->assertSame(409, $e->status());
                $this->assertSame('Debe quedar al menos un administrador activo.', $e->getMessage());
            }
        }

        $lastAdmin->refresh();
        $this->assertSame(Role::Admin, $lastAdmin->role);
        $this->assertTrue($lastAdmin->is_active);
    }

    public function test_change_own_password_keeps_only_the_current_session(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        foreach ([['actual', $user->id], ['otra', $user->id], ['ajena', $other->id]] as [$id, $userId]) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => time()]);
        }

        $this->users->changeOwnPassword($user, 'clave-nueva-1', 'actual');

        $this->assertSame(['actual', 'ajena'], DB::table('sessions')->orderBy('id')->pluck('id')->all());
    }

    public function test_a_new_password_invalidates_the_remember_token(): void
    {
        $user = User::factory()->create();
        $previous = $user->getRememberToken();

        $this->users->changeOwnPassword($user, 'clave-nueva-1', null);

        $this->assertNotSame($previous, $user->refresh()->getRememberToken());
    }
}
