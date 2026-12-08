<?php

namespace App\Shared\Http\Requests;

/**
 * Base de los listados paginados: valida page y per_page.
 *
 * Las subclases agregan sus filtros sobrescribiendo rules() y attributes()
 * y combinándolos con los de esta clase.
 */
abstract class PaginatedRequest extends ApiFormRequest
{
    public const DEFAULT_PER_PAGE = 15;

    public const MAX_PER_PAGE = 100;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'page' => 'página',
            'per_page' => 'resultados por página',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'page.min' => 'La página debe ser 1 o mayor.',
            'per_page.min' => 'Los resultados por página deben ser al menos 1.',
            'per_page.max' => 'Los resultados por página no pueden ser más de :max.',
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', self::DEFAULT_PER_PAGE);
    }
}
