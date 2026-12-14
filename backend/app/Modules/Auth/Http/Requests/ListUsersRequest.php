<?php

namespace App\Modules\Auth\Http\Requests;

use App\Shared\Http\Requests\PaginatedRequest;

class ListUsersRequest extends PaginatedRequest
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
            'include_inactive' => 'incluir desactivados',
        ];
    }

    /** Término de búsqueda sin espacios sobrantes; null si viene vacío. */
    public function search(): ?string
    {
        $search = trim((string) $this->validated('search', ''));

        return $search === '' ? null : $search;
    }

    public function includeInactive(): bool
    {
        return $this->boolean('include_inactive');
    }
}
