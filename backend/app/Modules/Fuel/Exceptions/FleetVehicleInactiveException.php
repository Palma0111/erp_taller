<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/** El proveedor dio de baja el vehículo: ya no se le despacha ni se le abren órdenes. */
final class FleetVehicleInactiveException extends DomainException
{
    public function __construct(public readonly string $plate)
    {
        parent::__construct("El vehículo {$plate} está inactivo en la flota.");
    }

    public function errorCode(): string
    {
        return 'FLEET_VEHICLE_INACTIVE';
    }

    public function status(): int
    {
        return 409;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    public function details(): array
    {
        return [['field' => 'fleet_vehicle_id', 'message' => $this->getMessage()]];
    }
}
