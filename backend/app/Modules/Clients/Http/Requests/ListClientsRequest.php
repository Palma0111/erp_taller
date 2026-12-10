<?php

namespace App\Modules\Clients\Http\Requests;

use App\Shared\Http\Requests\PaginatedRequest;

/**
 * Listado de clientes: paginación y búsqueda opcional por nombre o teléfono.
 */
class ListClientsRequest extends PaginatedRequest
{
    public const SEARCH_MAX_LENGTH = 100;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['sometimes', 'nullable', 'string', 'max:'.self::SEARCH_MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'search' => 'búsqueda',
        ];
    }

    /** Término de búsqueda sin espacios sobrantes; null si viene vacío. */
    public function search(): ?string
    {
        $search = trim((string) $this->validated('search', ''));

        return $search === '' ? null : $search;
    }
}
