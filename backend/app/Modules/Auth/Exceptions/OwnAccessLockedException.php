<?php

namespace App\Modules\Auth\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * El administrador intentó desactivarse o cambiarse el rol: se quedaría sin
 * acceso a lo que está haciendo. Otro administrador puede hacerlo.
 */
final class OwnAccessLockedException extends DomainException
{
    /**
     * @param  'role'|'is_active'  $field
     */
    public function __construct(public readonly string $field)
    {
        parent::__construct($field === 'role'
            ? 'No puedes cambiar tu propio rol.'
            : 'No puedes desactivar tu propia cuenta.');
    }

    public function errorCode(): string
    {
        return 'OWN_ACCESS_LOCKED';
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
