<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Exceptions\InvalidCredentialsException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Auth\StatefulGuard;

/**
 * Inicio y cierre de sesión con el guard "web", que Sanctum usa para las
 * peticiones del frontend. Recibe datos ya validados, nunca el Request; la
 * regeneración de la sesión es asunto del controlador.
 */
class AuthService
{
    public function __construct(private readonly AuthFactory $auth) {}

    /**
     * @throws InvalidCredentialsException
     */
    public function login(string $email, string $password): User
    {
        $guard = $this->guard();

        if (! $guard->attempt(['email' => $email, 'password' => $password])) {
            throw new InvalidCredentialsException;
        }

        /** @var User $user */
        $user = $guard->user();

        return $user;
    }

    public function logout(): void
    {
        $this->guard()->logout();
    }

    private function guard(): StatefulGuard
    {
        /** @var StatefulGuard $guard */
        $guard = $this->auth->guard('web');

        return $guard;
    }
}
