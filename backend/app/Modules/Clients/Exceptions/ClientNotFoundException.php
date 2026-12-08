<?php

namespace App\Modules\Clients\Exceptions;

use App\Shared\Exceptions\DomainException;

final class ClientNotFoundException extends DomainException
{
    public function __construct(public readonly int $clientId)
    {
        parent::__construct('Cliente no encontrado.');
    }

    public function errorCode(): string
    {
        return 'CLIENT_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
