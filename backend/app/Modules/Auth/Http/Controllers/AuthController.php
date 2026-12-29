<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Exceptions\SessionUnavailableException;
use App\Modules\Auth\Http\Middleware\ApplySimulatedRole;
use App\Modules\Auth\Http\Requests\LoginRequest;
use App\Modules\Auth\Http\Resources\UserResource;
use App\Modules\Auth\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    /**
     * @throws SessionUnavailableException
     */
    public function login(LoginRequest $request): UserResource
    {
        if (! $request->hasSession()) {
            throw new SessionUnavailableException;
        }

        $user = $this->auth->login($request->email(), $request->password());

        // Nuevo id de sesión al autenticarse: evita la fijación de sesión.
        $request->session()->regenerate();
        // Cada inicio de sesión empieza con el rol propio.
        $request->session()->forget(ApplySimulatedRole::SESSION_KEY);

        return UserResource::make($user);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return UserResource::make($request->user());
    }
}
