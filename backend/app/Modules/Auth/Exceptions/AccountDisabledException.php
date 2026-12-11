<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El usuario está desactivado. Al iniciar sesión es 403: la contraseña era
 * correcta, pero no puede entrar. Con una sesión ya abierta es 401, para que
 * el frontend vuelva al inicio de sesión.
 */
final class AccountDisabledException extends DomainException
{
    public function __construct(private readonly int $httpStatus = 403)
    {
        parent::__construct('Tu cuenta está desactivada. Habla con el administrador.');
    }

    public static function duringSession(): self
    {
        return new self(401);
    }

    public function errorCode(): string
    {
        return 'ACCOUNT_DISABLED';
    }

    public function status(): int
    {
        return $this->httpStatus;
    }
}
