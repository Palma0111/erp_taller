<?php

namespace App\Modules\Vehicles\Exceptions;

use App\Shared\Exceptions\DomainException;

final class VehiclePlateTakenException extends DomainException
{
    public function __construct(public readonly string $plate)
    {
        parent::__construct("Ya existe un vehículo con la placa {$plate}.");
    }

    public function errorCode(): string
    {
        return 'VEHICLE_PLATE_TAKEN';
    }

    public function status(): int
    {
        return 409;
    }
}
