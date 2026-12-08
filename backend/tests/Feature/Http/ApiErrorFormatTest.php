<?php

namespace Tests\Feature\Http;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Los errores genéricos de /api usan el formato uniforme
 * { "error": { "code", "message", "details" } }.
 */
class ApiErrorFormatTest extends TestCase
{
    public function test_unknown_route_returns_not_found_error(): void
    {
        $this->getJson('/api/no-existe')
            ->assertNotFound()
            ->assertExactJson([
                'error' => ['code' => 'NOT_FOUND', 'message' => 'Recurso no encontrado.', 'details' => []],
            ]);
    }

    public function test_non_numeric_client_id_returns_not_found_error(): void
    {
        $this->getJson('/api/clients/abc')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND');
    }

    public function test_wrong_http_method_returns_method_not_allowed_error(): void
    {
        $this->patchJson('/api/clients')
            ->assertMethodNotAllowed()
            ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED')
            ->assertJsonPath('error.message', 'Método no permitido para esta ruta.')
            ->assertHeader('Allow');
    }

    public function test_patch_is_not_allowed_on_a_client(): void
    {
        $this->patchJson('/api/clients/1', ['name' => 'Nombre'])
            ->assertMethodNotAllowed()
            ->assertJsonPath('error.code', 'METHOD_NOT_ALLOWED');
    }

    public function test_unauthenticated_request_returns_unauthenticated_error(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertExactJson([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'No autenticado.', 'details' => []],
            ]);
    }

    public function test_csrf_token_mismatch_returns_its_own_error(): void
    {
        // Las pruebas no validan CSRF, así que se simula el rechazo que hace
        // el middleware cuando falta o venció el token.
        Route::post('/api/_csrf-check', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

        $this->postJson('/api/_csrf-check')
            ->assertStatus(419)
            ->assertExactJson([
                'error' => [
                    'code' => 'CSRF_TOKEN_MISMATCH',
                    'message' => 'Tu sesión expiró. Recarga la página e inténtalo de nuevo.',
                    'details' => [],
                ],
            ]);
    }
}
