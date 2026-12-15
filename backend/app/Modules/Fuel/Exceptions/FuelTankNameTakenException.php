<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/** Ya hay un tanque con ese nombre, sin distinguir mayúsculas ni tildes. */
final class FuelTankNameTakenException extends DomainException
{
    public function __construct(public readonly string $name)
    {
        parent::__construct("Ya existe un tanque llamado «{$name}».");
    }

    public function errorCode(): string
    {
        return 'FUEL_TANK_NAME_TAKEN';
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
        return [['field' => 'name', 'message' => $this->getMessage()]];
    }
}
