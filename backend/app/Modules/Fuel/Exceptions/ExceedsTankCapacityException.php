<?php

namespace App\Modules\Fuel\Exceptions;

use App\Modules\Fuel\Support\FuelDecimal;
use App\Shared\Exceptions\DomainException;

/** Los galones del despacho no caben en el tanque del vehículo. */
final class ExceedsTankCapacityException extends DomainException
{
    public function __construct(public readonly string $plate, public readonly string $capacity)
    {
        parent::__construct(sprintf(
            'El tanque del vehículo %s es de %s galones: no le caben más.',
            $plate,
            FuelDecimal::readable($capacity),
        ));
    }

    public function errorCode(): string
    {
        return 'EXCEEDS_TANK_CAPACITY';
    }

    public function status(): int
    {
        return 422;
    }

    /**
     * @return list<array{field: string, message: string, capacity: string}>
     */
    public function details(): array
    {
        return [['field' => 'gallons', 'message' => $this->getMessage(), 'capacity' => $this->capacity]];
    }
}
