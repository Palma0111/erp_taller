<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;
use Throwable;

/**
 * El proveedor de la flota no respondió o respondió algo que no se puede leer.
 * Quien sincroniza no cambia nada y lo anota; los despachos siguen con la
 * copia interna.
 */
final class FleetProviderUnavailableException extends DomainException
{
    public function __construct(string $reason, ?Throwable $previous = null)
    {
        parent::__construct('El proveedor de la flota no está disponible: '.$reason, 0, $previous);
    }

    public function errorCode(): string
    {
        return 'FLEET_PROVIDER_UNAVAILABLE';
    }

    public function status(): int
    {
        return 503;
    }
}
