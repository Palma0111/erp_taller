<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El tanque ya tiene movimientos: cambiarle el combustible mezclaría en su
 * historial y su costo promedio galones de otro tipo.
 */
final class TankFuelTypeLockedException extends DomainException
{
    public function __construct(public readonly string $tankName)
    {
        parent::__construct("El combustible del tanque «{$tankName}» no se puede cambiar porque ya tiene movimientos.");
    }

    public function errorCode(): string
    {
        return 'TANK_FUEL_TYPE_LOCKED';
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
        return [['field' => 'fuel_type', 'message' => $this->getMessage()]];
    }
}
