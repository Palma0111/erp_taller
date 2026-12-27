<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Enums\FuelType;
use App\Shared\Http\Requests\PaginatedRequest;
use Illuminate\Validation\Rule;

/**
 * Tanques: paginación, búsqueda por nombre y los filtros fuel_type,
 * include_inactive=1 y low_stock=1.
 */
class ListFuelTanksRequest extends PaginatedRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'fuel_type' => ['sometimes', 'nullable', Rule::enum(FuelType::class)],
            'include_inactive' => ['sometimes', 'boolean'],
            'low_stock' => ['sometimes', 'boolean'],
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
            'low_stock' => 'solo bajo mínimo',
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

    public function onlyLowStock(): bool
    {
        return $this->boolean('low_stock');
    }

    public function includeInactive(): bool
    {
        return $this->boolean('include_inactive');
    }
}
