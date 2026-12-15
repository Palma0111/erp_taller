<?php

namespace App\Modules\Fuel\Exceptions;

use App\Shared\Exceptions\DomainException;

final class DispatchVoidedException extends DomainException
{
    public function __construct(public readonly int $dispatchId)
    {
        parent::__construct("El despacho #{$dispatchId} ya está anulado.");
    }

    public function errorCode(): string
    {
        return 'DISPATCH_VOIDED';
    }

    public function status(): int
    {
        return 409;
    }
}
