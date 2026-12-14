<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El correo identifica al usuario al iniciar sesión. La restricción UNIQUE de
 * la base lo garantiza también; esta excepción da un error claro.
 */
final class UserEmailTakenException extends DomainException
{
    public function __construct(public readonly string $email)
    {
        parent::__construct("Ya existe un usuario con el correo {$email}.");
    }

    public function errorCode(): string
    {
        return 'USER_EMAIL_TAKEN';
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
        return [['field' => 'email', 'message' => $this->getMessage()]];
    }
}
