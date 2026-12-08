<?php

namespace App\Shared\Exceptions;

use RuntimeException;

/**
 * Error de negocio con un código estable para el cliente de la API.
 *
 * Cada módulo define sus propias subclases. La conversión a respuesta HTTP
 * ocurre únicamente en bootstrap/app.php.
 */
abstract class DomainException extends RuntimeException
{
    /** Código estable en mayúsculas, por ejemplo CLIENT_NOT_FOUND. */
    abstract public function errorCode(): string;

    /** Código de estado HTTP con el que se responde. */
    abstract public function status(): int;
}
