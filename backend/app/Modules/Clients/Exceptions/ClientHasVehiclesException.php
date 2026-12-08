<?php

namespace App\Modules\Clients\Exceptions;

use App\Shared\Exceptions\DomainException;

final class ClientHasVehiclesException extends DomainException
{
    public function __construct(public readonly int $clientId)
    {
        parent::__construct('No se puede eliminar el cliente porque tiene vehículos registrados.');
    }

    public function errorCode(): string
    {
        return 'CLIENT_HAS_VEHICLES';
    }

    public function status(): int
    {
        return 409;
    }
}
