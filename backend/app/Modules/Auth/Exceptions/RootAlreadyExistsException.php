<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * Solo hay una cuenta root.
 */
final class RootAlreadyExistsException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Ya existe una cuenta root.');
    }

    public function errorCode(): string
    {
        return 'ROOT_ALREADY_EXISTS';
    }

    public function status(): int
    {
        return 409;
    }
}
