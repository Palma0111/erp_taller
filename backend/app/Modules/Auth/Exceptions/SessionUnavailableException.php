<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * La petición no trae sesión: Sanctum solo la inicia para los orígenes de
 * SANCTUM_STATEFUL_DOMAINS. Suele indicar un origen mal configurado, por
 * ejemplo abrir el frontend en 127.0.0.1 en lugar de localhost.
 */
final class SessionUnavailableException extends DomainException
{
    public function __construct()
    {
        parent::__construct('El inicio de sesión solo está disponible desde el frontend de la aplicación.');
    }

    public function errorCode(): string
    {
        return 'SESSION_UNAVAILABLE';
    }

    public function status(): int
    {
        return 400;
    }
}
