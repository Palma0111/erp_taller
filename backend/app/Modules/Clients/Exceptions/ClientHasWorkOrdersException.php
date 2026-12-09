<?php

namespace App\Modules\Clients\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * Las OT guardan al cliente del momento: aunque ya no tenga vehículos, su
 * historial debe conservarse.
 */
final class ClientHasWorkOrdersException extends DomainException
{
    public function __construct(public readonly int $clientId)
    {
        parent::__construct('No se puede eliminar el cliente porque tiene órdenes de trabajo.');
    }

    public function errorCode(): string
    {
        return 'CLIENT_HAS_WORK_ORDERS';
    }

    public function status(): int
    {
        return 409;
    }
}
