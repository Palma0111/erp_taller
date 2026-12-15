<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

final class FleetVehicleNotFoundException extends DomainException
{
    public function __construct(public readonly int $fleetVehicleId)
    {
        parent::__construct('Vehículo de la flota no encontrado.');
    }

    public function errorCode(): string
    {
        return 'FLEET_VEHICLE_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
