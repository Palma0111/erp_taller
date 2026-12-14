<?php

namespace Tests\Feature\Dashboard;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sin sesión, el Panel responde 401 en el formato de error común.
 */
class DashboardGuestTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_receives_unauthenticated_error(): void
    {
        $this->getJson('/api/dashboard')
            ->assertUnauthorized()
            ->assertExactJson([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'No autenticado.', 'details' => []],
            ]);
    }
}
