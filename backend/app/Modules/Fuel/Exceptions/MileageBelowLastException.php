<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El kilometraje es menor que el último registrado del vehículo: el de su
 * despacho anterior o, si no tiene, el que trae el proveedor.
 */
final class MileageBelowLastException extends DomainException
{
    public function __construct(public readonly string $plate, public readonly int $lastOdometer)
    {
        parent::__construct(sprintf(
            'El kilometraje no puede ser menor que el último registrado del vehículo %s: %s km.',
            $plate,
            number_format($lastOdometer, 0, '.', ','),
        ));
    }

    public function errorCode(): string
    {
        return 'MILEAGE_BELOW_LAST';
    }

    public function status(): int
    {
        return 422;
    }

    /**
     * @return list<array{field: string, message: string, last_odometer: int}>
     */
    public function details(): array
    {
        return [['field' => 'odometer', 'message' => $this->getMessage(), 'last_odometer' => $this->lastOdometer]];
    }
}
