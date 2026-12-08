<?php

namespace App\Modules\Vehicles\Exceptions;

use App\Shared\Exceptions\DomainException;

final class VehicleVinTakenException extends DomainException
{
    public function __construct(public readonly string $vin)
    {
        parent::__construct("Ya existe un vehículo con el VIN {$vin}.");
    }

    public function errorCode(): string
    {
        return 'VEHICLE_VIN_TAKEN';
    }

    public function status(): int
    {
        return 409;
    }
}
