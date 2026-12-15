<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Enums\FuelType;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * La existencia y el costo promedio no se reciben: los cambian las entradas,
 * los ajustes y los despachos. Si llegan en el cuerpo, se ignoran. Un tanque
 * nuevo empieza vacío.
 */
class StoreFuelTankRequest extends ApiFormRequest
{
    /** Galones: hasta un millón, de sobra para un tanque propio y dentro de DECIMAL(12,3). */
    public const MAX_GALLONS = '999999.999';

    /** Costo por galón: con este tope, galones × costo cabe en DECIMAL(14,4). */
    public const MAX_UNIT_COST = '9999.9999';

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'fuel_type' => ['required', Rule::enum(FuelType::class)],
            'capacity' => ['bail', 'required', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.self::MAX_GALLONS],
            'min_stock' => ['sometimes', 'numeric', 'decimal:0,3', 'min:0', 'lte:capacity'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'fuel_type' => 'combustible',
            'capacity' => 'capacidad',
            'min_stock' => 'existencia mínima',
            'is_active' => 'activo',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'capacity.gt' => 'La capacidad debe ser mayor que 0.',
            'capacity.decimal' => 'La capacidad puede tener como máximo 3 decimales.',
            'min_stock.decimal' => 'La existencia mínima puede tener como máximo 3 decimales.',
            'min_stock.lte' => 'La existencia mínima no puede pasar la capacidad.',
        ];
    }
}
