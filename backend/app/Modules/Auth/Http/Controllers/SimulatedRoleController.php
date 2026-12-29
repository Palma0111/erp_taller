<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Exceptions\SessionUnavailableException;
use App\Modules\Auth\Http\Middleware\ApplySimulatedRole;
use App\Modules\Auth\Http\Requests\SimulateRoleRequest;
use App\Modules\Auth\Http\Resources\UserResource;
use Illuminate\Http\Request;

/**
 * Simular un rol para probarlo sin cambiar de usuario. Solo cambia los
 * permisos de esta sesión: lo que se registre sigue a nombre del usuario real.
 */
class SimulatedRoleController extends Controller
{
    /**
     * @throws SessionUnavailableException
     */
    public function update(SimulateRoleRequest $request): UserResource
    {
        if (! $request->hasSession()) {
            throw new SessionUnavailableException;
        }

        $role = $request->role();
        $request->session()->put(ApplySimulatedRole::SESSION_KEY, $role->value);
        $request->user()->simulateRole($role);

        return UserResource::make($request->user());
    }

    /** Vuelve al rol propio. Sin simulación activa no cambia nada. */
    public function destroy(Request $request): UserResource
    {
        if ($request->hasSession()) {
            $request->session()->forget(ApplySimulatedRole::SESSION_KEY);
        }
        $request->user()->simulateRole(null);

        return UserResource::make($request->user());
    }
}
