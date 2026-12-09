<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * Un vehículo solo puede tener una orden recibida o en proceso a la vez.
 */
final class VehicleHasOpenWorkOrderException extends DomainException
{
    public function __construct(
        public readonly int $vehicleId,
        public readonly string $openFolio,
    ) {
        parent::__construct("El vehículo ya tiene una orden abierta: {$openFolio}. Termínala o cancélala antes de abrir otra.");
    }

    public function errorCode(): string
    {
        return 'VEHICLE_HAS_OPEN_WORK_ORDER';
    }

    public function status(): int
    {
        return 409;
    }
}
