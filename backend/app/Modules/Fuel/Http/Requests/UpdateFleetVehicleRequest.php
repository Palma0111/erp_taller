<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Validator;

/**
 * PATCH de un vehículo de la flota: solo los datos propios del ERP, y solo los
 * que se envían. Un campo en null se vacía. Los datos del proveedor no se
 * reciben: si llegan, se ignoran.
 */
class UpdateFleetVehicleRequest extends ApiFormRequest
{
    /** DECIMAL(10,3). */
    public const MAX_GALLONS = '9999999.999';

    /** DECIMAL(8,2). */
    public const MAX_KM_PER_GALLON = '999999.99';

    /** Campos que se pueden cambiar. */
    public const FIELDS = ['local_tank_capacity', 'expected_km_per_gallon'];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'local_tank_capacity' => ['sometimes', 'nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.self::MAX_GALLONS],
            'expected_km_per_gallon' => ['sometimes', 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.self::MAX_KM_PER_GALLON],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'local_tank_capacity' => 'capacidad del tanque',
            'expected_km_per_gallon' => 'rendimiento esperado',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'gt' => 'El campo :attribute debe ser mayor que 0.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(self::FIELDS)) {
                    $validator->errors()->add('local_tank_capacity', 'Envía la capacidad del tanque, el rendimiento esperado o ambos.');
                }
            },
        ];
    }
}
