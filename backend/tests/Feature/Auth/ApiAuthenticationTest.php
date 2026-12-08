<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    public function test_guest_receives_json_401_when_requesting_current_user(): void
    {
        $this->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_guest_receives_json_401_without_accept_header(): void
    {
        $this->get('/api/auth/me')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/json');
    }
}
