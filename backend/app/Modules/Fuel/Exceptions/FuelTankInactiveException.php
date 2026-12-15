<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/** Un tanque desactivado no recibe entradas, ajustes ni despachos. */
final class FuelTankInactiveException extends DomainException
{
    public function __construct(public readonly string $tankName)
    {
        parent::__construct("El tanque «{$tankName}» está desactivado. Actívalo para registrar movimientos.");
    }

    public function errorCode(): string
    {
        return 'FUEL_TANK_INACTIVE';
    }

    public function status(): int
    {
        return 409;
    }
}
