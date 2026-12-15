<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

/** Un despacho solo se anula el mismo día, en la zona horaria del taller. */
final class VoidWindowClosedException extends DomainException
{
    public function __construct(public readonly int $dispatchId, public readonly string $dispatchDate)
    {
        parent::__construct("El despacho #{$dispatchId} es del {$dispatchDate}: solo se puede anular el mismo día.");
    }

    public function errorCode(): string
    {
        return 'VOID_WINDOW_CLOSED';
    }

    public function status(): int
    {
        return 409;
    }
}
