<?php

namespace App\Modules\WorkOrders\Http\Requests;

use App\Modules\Vehicles\Http\Requests\StoreVehicleRequest;
use App\Shared\Http\Requests\ApiFormRequest;

/**
 * Abre una orden. El cliente sale del vehículo y el creador de la sesión;
 * el servicio rechaza un kilometraje menor que el del vehículo.
 */
class StoreWorkOrderRequest extends ApiFormRequest
{
    public const TEXT_MAX_LENGTH = 2000;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'vehicle_id' => ['required', 'integer', 'exists:vehicles,id'],
            'mileage_in' => ['required', 'integer', 'min:0', 'max:'.StoreVehicleRequest::MAX_MILEAGE],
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
            'vehicle_id' => 'vehículo',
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
