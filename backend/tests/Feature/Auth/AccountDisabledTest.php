<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Un usuario desactivado no entra ni conserva su sesión (Issue #52).
 */
class AccountDisabledTest extends TestCase
{
    use RefreshDatabase;

    private const FRONTEND_ORIGIN = 'http://localhost:5173';

    private const PASSWORD = 'clave-segura-1';

    private const DISABLED = [
        'error' => [
            'code' => 'ACCOUNT_DISABLED',
            'message' => 'Tu cuenta está desactivada. Habla con el administrador.',
            'details' => [],
        ],
    ];

    public function test_disabled_user_with_the_right_password_cannot_log_in(): void
    {
        User::factory()->inactive()->create(['email' => 'ana@taller.test', 'password' => self::PASSWORD]);

        $this->withHeader('Origin', self::FRONTEND_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'ana@taller.test', 'password' => self::PASSWORD])
            ->assertForbidden()
            ->assertExactJson(self::DISABLED);

        $this->assertGuest('web');
    }

    public function test_disabled_user_with_a_wrong_password_gets_the_usual_error(): void
    {
        User::factory()->inactive()->create(['email' => 'ana@taller.test', 'password' => self::PASSWORD]);

        $this->withHeader('Origin', self::FRONTEND_ORIGIN)
            ->postJson('/api/auth/login', ['email' => 'ana@taller.test', 'password' => 'otra-clave'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS');
    }

    public function test_open_session_ends_on_the_next_request_after_deactivation(): void
    {
        $user = User::factory()->create(['email' => 'ana@taller.test', 'password' => self::PASSWORD]);
        $this->withHeader('Origin', self::FRONTEND_ORIGIN);

        $this->postJson('/api/auth/login', ['email' => 'ana@taller.test', 'password' => self::PASSWORD])->assertOk();
        $this->getJson('/api/work-orders')->assertOk();

        $user->update(['is_active' => false]);
        // Cada petición real vuelve a cargar al usuario de la sesión; en la
        // prueba, el guard lo conserva en memoria entre peticiones.
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/work-orders')->assertUnauthorized()->assertExactJson(self::DISABLED);
        $this->assertGuest('web');
    }

    public function test_disabled_user_is_rejected_on_every_protected_route(): void
    {
        Sanctum::actingAs(User::factory()->inactive()->create());

        $this->getJson('/api/auth/me')->assertUnauthorized()->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
        $this->getJson('/api/work-orders')->assertUnauthorized()->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
        $this->postJson('/api/work-orders', [])->assertUnauthorized()->assertJsonPath('error.code', 'ACCOUNT_DISABLED');
    }
}
