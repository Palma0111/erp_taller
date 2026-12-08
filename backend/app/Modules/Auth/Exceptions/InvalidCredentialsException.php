<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * Correo o contraseña incorrectos. El mensaje es el mismo en ambos casos para
 * no revelar qué correos están registrados. Es 422 y no 401: 401 significa
 * "no hay sesión" y el frontend lo usa para volver al inicio de sesión.
 */
final class InvalidCredentialsException extends DomainException
{
    public function __construct()
    {
        parent::__construct('El correo o la contraseña no son correctos.');
    }

    public function errorCode(): string
    {
        return 'INVALID_CREDENTIALS';
    }

    public function status(): int
    {
        return 422;
    }
}
