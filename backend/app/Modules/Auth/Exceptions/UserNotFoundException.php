<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

final class UserNotFoundException extends DomainException
{
    public function __construct(public readonly int $userId)
    {
        parent::__construct('Usuario no encontrado.');
    }

    public function errorCode(): string
    {
        return 'USER_NOT_FOUND';
    }

    public function status(): int
    {
        return 404;
    }
}
