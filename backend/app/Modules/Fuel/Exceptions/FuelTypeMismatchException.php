<?php

namespace App\Modules\Fuel\Exceptions;

use App\Modules\Fuel\Enums\FuelType;
use App\Shared\Exceptions\DomainException;

/** El tanque tiene un combustible distinto del que usa el vehículo. */
final class FuelTypeMismatchException extends DomainException
{
    public function __construct(string $tankName, FuelType $tankFuel, string $plate, FuelType $vehicleFuel)
    {
        parent::__construct(sprintf(
            'El tanque «%s» tiene %s y el vehículo %s usa %s.',
            $tankName,
            mb_strtolower($tankFuel->label()),
            $plate,
            mb_strtolower($vehicleFuel->label()),
        ));
    }

    public function errorCode(): string
    {
        return 'FUEL_TYPE_MISMATCH';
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
        return [['field' => 'fuel_tank_id', 'message' => $this->getMessage()]];
    }
}
