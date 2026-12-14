<?php

namespace App\Modules\WorkOrders\Exceptions;

use App\Shared\Exceptions\DomainException;

/**
 * Quien solo puede editar el diagnóstico y las notas intentó cambiar otro
 * campo de la orden. Usa el mismo código que cualquier falta de permiso.
 */
final class WorkOrderFieldsForbiddenException extends DomainException
{
    /**
     * @param  list<string>  $fields
     */
    public function __construct(public readonly array $fields)
    {
        parent::__construct('Solo puedes cambiar el diagnóstico y las notas.');
    }

    public function errorCode(): string
    {
        return 'FORBIDDEN';
    }

    public function status(): int
    {
        return 403;
    }

    public function details(): array
    {
        return array_map(
            fn (string $field): array => ['field' => $field, 'message' => 'No tienes permiso para cambiar este campo.'],
            $this->fields,
        );
    }
}
