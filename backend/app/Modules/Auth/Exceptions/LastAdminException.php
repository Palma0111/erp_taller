<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El cambio dejaría el sistema sin ningún administrador activo, y nadie
 * podría volver a gestionar usuarios desde la interfaz.
 */
final class LastAdminException extends DomainException
{
    /**
     * @param  'role'|'is_active'  $field
     */
    public function __construct(public readonly string $field)
    {
        parent::__construct('Debe quedar al menos un administrador activo.');
    }

    public function errorCode(): string
    {
        return 'LAST_ADMIN';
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
        return [['field' => $this->field, 'message' => $this->getMessage()]];
    }
}
