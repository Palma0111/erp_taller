<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Sesión por cookie de Sanctum: login, logout, usuario actual, límite de
 * intentos, cookie CSRF y CORS. Las peticiones "del frontend" llevan el
 * origen de SANCTUM_STATEFUL_DOMAINS (phpunit.xml), como lo haría el navegador.
 */
class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    private const FRONTEND_ORIGIN = 'http://localhost:5173';

    private const PASSWORD = 'clave-segura-1';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'name' => 'Ana Gómez',
            'email' => 'ana@taller.test',
            'password' => self::PASSWORD,
        ]);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function login(array $credentials): TestResponse
    {
        return $this->withHeader('Origin', self::FRONTEND_ORIGIN)
            ->postJson('/api/auth/login', $credentials);
    }

    // --- POST /api/auth/login ---------------------------------------------

    public function test_login_starts_session_and_returns_user(): void
    {
        $this->login(['email' => 'ana@taller.test', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $this->user->id,
                    'name' => 'Ana Gómez',
                    'email' => 'ana@taller.test',
                    'role' => 'admin',
                    'role_label' => 'Administrador',
                    'permissions' => [
                        'clients.view',
                        'vehicles.view',
                        'work_orders.view',
                        'products.view',
                        'fuel.view',
                        'clients.manage',
                        'vehicles.manage',
                        'work_orders.manage',
                        'work_orders.diagnose',
                        'work_orders.progress',
                        'work_orders.close',
                        'work_orders.items',
                        'products.manage',
                        'stock.manage',
                        'settings.manage',
                        'users.manage',
                        'fuel.dispatch',
                        'fuel.stock',
                        'fuel.manage',
                        'fuel.costs',
                    ],
                ],
            ]);

        $this->assertAuthenticatedAs($this->user, 'web');
    }

    public function test_login_ignores_email_case(): void
    {
        $this->login(['email' => 'ANA@Taller.test', 'password' => self::PASSWORD])->assertOk();

        $this->assertAuthenticatedAs($this->user, 'web');
    }

    public function test_wrong_password_returns_invalid_credentials(): void
    {
        $this->login(['email' => 'ana@taller.test', 'password' => 'otra-clave'])
            ->assertUnprocessable()
            ->assertExactJson([
                'error' => [
                    'code' => 'INVALID_CREDENTIALS',
                    'message' => 'El correo o la contraseña no son correctos.',
                    'details' => [],
                ],
            ]);

        $this->assertGuest('web');
    }

    public function test_unknown_email_returns_the_same_error_as_a_wrong_password(): void
    {
        $this->login(['email' => 'nadie@taller.test', 'password' => self::PASSWORD])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'INVALID_CREDENTIALS')
            ->assertJsonPath('error.message', 'El correo o la contraseña no son correctos.');

        $this->assertGuest('web');
    }

    public function test_login_validates_fields_in_spanish(): void
    {
        $this->login(['email' => 'no-es-correo', 'password' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details', [
                [
                    'field' => 'email',
                    'message' => 'El campo correo electrónico debe ser un correo electrónico válido.',
                ],
                ['field' => 'password', 'message' => 'El campo contraseña es obligatorio.'],
            ]);
    }

    public function test_login_outside_the_frontend_has_no_session(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'ana@taller.test', 'password' => self::PASSWORD])
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'SESSION_UNAVAILABLE')
            ->assertJsonPath(
                'error.message',
                'El inicio de sesión solo está disponible desde el frontend de la aplicación.',
            );

        $this->assertGuest('web');
    }

    public function test_sixth_attempt_within_a_minute_is_rejected(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->login(['email' => 'ana@taller.test', 'password' => 'otra-clave'])
                ->assertUnprocessable();
        }

        $this->login(['email' => 'ana@taller.test', 'password' => self::PASSWORD])
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'TOO_MANY_REQUESTS');

        $this->assertGuest('web');
    }

    public function test_attempt_limit_is_per_email(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->login(['email' => 'otra@taller.test', 'password' => 'otra-clave']);
        }

        $this->login(['email' => 'ana@taller.test', 'password' => self::PASSWORD])->assertOk();
    }

    // --- POST /api/auth/logout --------------------------------------------

    public function test_logout_ends_session(): void
    {
        $this->login(['email' => 'ana@taller.test', 'password' => self::PASSWORD])->assertOk();

        $this->withHeader('Origin', self::FRONTEND_ORIGIN)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertGuest('web');
    }

    // --- GET /api/auth/me -------------------------------------------------

    public function test_me_returns_current_user(): void
    {
        Sanctum::actingAs($this->user);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $this->user->id,
                    'name' => 'Ana Gómez',
                    'email' => 'ana@taller.test',
                    'role' => 'admin',
                    'role_label' => 'Administrador',
                    'permissions' => [
                        'clients.view',
                        'vehicles.view',
                        'work_orders.view',
                        'products.view',
                        'fuel.view',
                        'clients.manage',
                        'vehicles.manage',
                        'work_orders.manage',
                        'work_orders.diagnose',
                        'work_orders.progress',
                        'work_orders.close',
                        'work_orders.items',
                        'products.manage',
                        'stock.manage',
                        'settings.manage',
                        'users.manage',
                        'fuel.dispatch',
                        'fuel.stock',
                        'fuel.manage',
                        'fuel.costs',
                    ],
                ],
            ]);
    }

    public function test_me_and_logout_require_session(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');

        $this->postJson('/api/auth/logout')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'UNAUTHENTICATED');
    }

    // --- Cookie CSRF y CORS -----------------------------------------------

    public function test_csrf_cookie_route_sets_the_xsrf_cookie(): void
    {
        $this->withHeader('Origin', self::FRONTEND_ORIGIN)
            ->get('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN');
    }

    public function test_cors_allows_the_frontend_with_credentials(): void
    {
        $this->preflight(self::FRONTEND_ORIGIN)
            ->assertHeader('Access-Control-Allow-Origin', self::FRONTEND_ORIGIN)
            ->assertHeader('Access-Control-Allow-Credentials', 'true');
    }

    public function test_cors_never_allows_other_origins(): void
    {
        // Con un único origen configurado se responde siempre ese origen; el
        // navegador bloquea al sitio ajeno porque no coincide con el suyo.
        $allowed = $this->preflight('https://otro-sitio.example')
            ->headers->get('Access-Control-Allow-Origin');

        $this->assertNotSame('https://otro-sitio.example', $allowed);
        $this->assertNotSame('*', $allowed);
    }

    private function preflight(string $origin): TestResponse
    {
        return $this->call('OPTIONS', '/api/auth/login', server: [
            'HTTP_ORIGIN' => $origin,
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        ]);
    }
}
