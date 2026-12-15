<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

final class FuelTankNotFoundException extends DomainException
{
    public function __construct(public readonly int $tankId)
    {
        parent::__construct('Tanque de combustible no encontrado.');
    }

    public function errorCode(): string
    {
        return 'FUEL_TANK_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
