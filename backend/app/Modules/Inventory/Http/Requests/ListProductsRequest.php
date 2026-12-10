<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Shared\Http\Requests\PaginatedRequest;

/**
 * Catálogo: paginación, búsqueda por código o nombre, y dos filtros
 * (low_stock=1 y include_inactive=1).
 */
class ListProductsRequest extends PaginatedRequest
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
            'low_stock' => ['sometimes', 'boolean'],
            'include_inactive' => ['sometimes', 'boolean'],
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
            'low_stock' => 'bajo mínimo',
            'include_inactive' => 'incluir desactivados',
        ];
    }

    /** Término de búsqueda sin espacios sobrantes; null si viene vacío. */
    public function search(): ?string
    {
        $search = trim((string) $this->validated('search', ''));

        return $search === '' ? null : $search;
    }

    public function lowStock(): bool
    {
        return $this->boolean('low_stock');
    }

    public function includeInactive(): bool
    {
        return $this->boolean('include_inactive');
    }
}
