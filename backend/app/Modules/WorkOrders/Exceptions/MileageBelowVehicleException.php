<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El kilometraje de entrada es menor que el último conocido del vehículo: el
 * de la API o el de una orden anterior.
 */
final class MileageBelowVehicleException extends DomainException
{
    public function __construct(public readonly int $vehicleMileage)
    {
        parent::__construct(sprintf(
            'El kilometraje de entrada no puede ser menor que el último registrado del vehículo (%s km).',
            number_format($vehicleMileage),
        ));
    }

    public function errorCode(): string
    {
        return 'MILEAGE_BELOW_VEHICLE';
    }

    public function status(): int
    {
        return 422;
    }

    /**
     * Ligado al campo, igual que un error de validación, para mostrarlo junto a él.
     *
     * @return list<array{field: string, message: string}>
     */
    public function details(): array
    {
        return [['field' => 'mileage_in', 'message' => $this->getMessage()]];
    }
}
