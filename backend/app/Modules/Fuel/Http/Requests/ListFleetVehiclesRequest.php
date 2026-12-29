<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Enums\FuelType;
use App\Shared\Http\Requests\PaginatedRequest;
use Illuminate\Validation\Rule;

/**
 * Flota: paginación, búsqueda por placa, marca, modelo, identificador
 * externo o conductor activo, y los filtros fuel_type e include_inactive=1.
 */
class ListFleetVehiclesRequest extends PaginatedRequest
{
    public const SEARCH_MAX_LENGTH = 100;

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['sometimes', 'nullable', 'string', 'max:'.self::SEARCH_MAX_LENGTH],
            'fuel_type' => ['sometimes', 'nullable', Rule::enum(FuelType::class)],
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
            'fuel_type' => 'combustible',
            'include_inactive' => 'incluir desactivados',
        ];
    }

    public function search(): ?string
    {
        $search = trim((string) $this->validated('search', ''));

        return $search === '' ? null : $search;
    }

    public function fuelType(): ?FuelType
    {
        $value = $this->validated('fuel_type');

        return $value === null ? null : FuelType::from($value);
    }

    public function includeInactive(): bool
    {
        return $this->boolean('include_inactive');
    }
}
