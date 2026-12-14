<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Http\Requests\ChangeOwnPasswordRequest;
use App\Modules\Auth\Services\UserService;
use Illuminate\Http\Response;

/**
 * Mi cuenta: lo que cada usuario cambia de sí mismo.
 */
class AccountController extends Controller
{
    public function __construct(private readonly UserService $users) {}

    /** Las demás sesiones del usuario se cierran; la actual sigue abierta. */
    public function changePassword(ChangeOwnPasswordRequest $request): Response
    {
        $this->users->changeOwnPassword(
            $request->user(),
            $request->password(),
            $request->hasSession() ? $request->session()->getId() : null,
        );

        return response()->noContent();
    }
}
