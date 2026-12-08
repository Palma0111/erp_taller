<?php

namespace App\Modules\Vehicles\Exceptions;

use App\Shared\Exceptions\DomainException;

final class VehicleNotFoundException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Vehículo no encontrado.');
    }

    public function errorCode(): string
    {
        return 'VEHICLE_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
