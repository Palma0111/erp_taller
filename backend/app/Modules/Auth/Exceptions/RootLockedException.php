<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * La cuenta root no se edita, no se desactiva ni recibe contraseña desde la
 * gestión de usuarios: así un administrador no puede entrar con ella.
 */
final class RootLockedException extends DomainException
{
    public function __construct()
    {
        parent::__construct('La cuenta root no se puede modificar desde Usuarios.');
    }

    public function errorCode(): string
    {
        return 'ROOT_LOCKED';
    }

    public function status(): int
    {
        return 409;
    }
}
