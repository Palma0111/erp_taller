<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El administrador intentó asignarse una contraseña como a otro usuario. La
 * propia se cambia en Mi cuenta, que pide la actual.
 */
final class UseAccountPasswordException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Para cambiar tu contraseña usa Mi cuenta.');
    }

    public function errorCode(): string
    {
        return 'USE_ACCOUNT_PASSWORD';
    }

    public function status(): int
    {
        return 409;
    }
}
