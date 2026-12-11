<?php

namespace App\Modules\Auth\Http\Middleware;

use App\Models\User;
use App\Modules\Auth\Exceptions\AccountDisabledException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rechaza a un usuario desactivado aunque tenga una sesión abierta: la cierra
 * y responde 401 ACCOUNT_DISABLED. Va después de auth:sanctum.
 */
class EnsureUserIsActive
{
    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AccountDisabledException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            throw AccountDisabledException::duringSession();
        }

        return $next($request);
    }
}
