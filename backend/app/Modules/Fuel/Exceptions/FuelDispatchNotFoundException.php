<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

final class FuelDispatchNotFoundException extends DomainException
{
    public function __construct(public readonly int $dispatchId)
    {
        parent::__construct('Despacho de combustible no encontrado.');
    }

    public function errorCode(): string
    {
        return 'FUEL_DISPATCH_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
