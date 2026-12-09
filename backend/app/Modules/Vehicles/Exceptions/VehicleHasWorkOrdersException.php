<?php

namespace App\Modules\Vehicles\Exceptions;

use App\Shared\Exceptions\DomainException;

final class VehicleHasWorkOrdersException extends DomainException
{
    public function __construct(public readonly int $vehicleId)
    {
        parent::__construct('No se puede eliminar el vehículo porque tiene órdenes de trabajo.');
    }

    public function errorCode(): string
    {
        return 'VEHICLE_HAS_WORK_ORDERS';
    }

    public function status(): int
    {
        return 409;
    }
}
