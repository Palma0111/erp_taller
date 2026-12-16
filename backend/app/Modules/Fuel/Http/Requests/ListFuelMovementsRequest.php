<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Enums\FuelMovementType;
use App\Shared\Http\Requests\PaginatedRequest;
use Illuminate\Validation\Rule;

/** Historial de un tanque: paginación y el filtro type. */
class ListFuelMovementsRequest extends PaginatedRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'type' => ['sometimes', 'nullable', Rule::enum(FuelMovementType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'type' => 'tipo de movimiento',
        ];
    }

    public function type(): ?FuelMovementType
    {
        $value = $this->validated('type');

        return $value === null ? null : FuelMovementType::from($value);
    }
}
