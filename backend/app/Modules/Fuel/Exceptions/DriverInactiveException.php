<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/** El proveedor dio de baja al conductor. */
final class DriverInactiveException extends DomainException
{
    public function __construct(public readonly string $driverName)
    {
        parent::__construct("El conductor {$driverName} está inactivo.");
    }

    public function errorCode(): string
    {
        return 'DRIVER_INACTIVE';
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
        return [['field' => 'driver_id', 'message' => $this->getMessage()]];
    }
}
