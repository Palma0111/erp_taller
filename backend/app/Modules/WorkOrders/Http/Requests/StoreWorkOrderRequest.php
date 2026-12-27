<?php

namespace App\Modules\WorkOrders\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;

/**
 * Abre una orden sobre un vehículo de la flota. El conductor sale del
 * vehículo y el creador de la sesión; el servicio rechaza un vehículo
 * inactivo y un kilometraje menor que el último conocido.
 */
class StoreWorkOrderRequest extends ApiFormRequest
{
    public const TEXT_MAX_LENGTH = 2000;

    /** Límite de la columna INT UNSIGNED. */
    public const MAX_MILEAGE = 4_294_967_295;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'fleet_vehicle_id' => ['required', 'integer', 'exists:fleet_vehicles,id'],
            'mileage_in' => ['required', 'integer', 'min:0', 'max:'.self::MAX_MILEAGE],
            'reported_issue' => ['required', 'string', 'max:'.self::TEXT_MAX_LENGTH],
            // Al abrirla, la promesa no puede quedar en el pasado.
            'promised_at' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'fleet_vehicle_id' => 'vehículo',
            'mileage_in' => 'kilometraje de entrada',
            'reported_issue' => 'falla reportada',
            'promised_at' => 'fecha prometida',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'promised_at.after_or_equal' => 'La fecha prometida no puede ser anterior a hoy.',
        ];
    }
}
