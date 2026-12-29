<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplica al usuario el rol que está simulando, guardado en su sesión. Va
 * después de auth:sanctum y antes de los permisos (can:).
 *
 * Solo root simula: en cualquier otro usuario, lo que hubiera quedado en la
 * sesión se ignora.
 */
class ApplySimulatedRole
{
    public const SESSION_KEY = 'auth.simulated_role';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->is_root && $request->hasSession()) {
            $user->simulateRole(Role::tryFrom((string) $request->session()->get(self::SESSION_KEY)));
        }

        return $next($request);
    }
}
