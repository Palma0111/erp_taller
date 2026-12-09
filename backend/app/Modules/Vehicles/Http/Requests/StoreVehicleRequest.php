<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Modules\Vehicles\Support\PlateNormalizer;
use App\Shared\Http\Requests\ApiFormRequest;

class StoreVehicleRequest extends ApiFormRequest
{
    public const MIN_YEAR = 1950;

    /** Límite de la columna INT UNSIGNED; también limita el kilometraje de entrada de una OT. */
    public const MAX_MILEAGE = 4_294_967_295;

    /**
     * La placa y el VIN se validan ya normalizados, igual que se guardan.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('plate'))) {
            $this->merge(['plate' => PlateNormalizer::normalize($this->input('plate'))]);
        }

        if (is_string($this->input('vin'))) {
            $this->merge(['vin' => mb_strtoupper(trim($this->input('vin')))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'client_id' => ['required', 'integer', 'exists:clients,id'],
            'plate' => ['bail', 'required', 'string', 'max:15', 'regex:/^[A-Z0-9]+$/'],
            'brand' => ['required', 'string', 'max:50'],
            'model' => ['required', 'string', 'max:50'],
            'color' => ['required', 'string', 'max:30'],
            'year' => ['required', 'integer', 'between:'.self::MIN_YEAR.','.(now()->year + 1)],
            'mileage' => ['required', 'integer', 'min:0', 'max:'.self::MAX_MILEAGE],
            // Un VIN real no usa I, O ni Q para no confundirlas con 1 y 0.
            'vin' => ['bail', 'nullable', 'string', 'size:17', 'regex:/^[A-HJ-NPR-Z0-9]{17}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'client_id' => 'cliente',
            'plate' => 'placa',
            'brand' => 'marca',
            'model' => 'modelo',
            'color' => 'color',
            'year' => 'año',
            'mileage' => 'kilometraje',
            'vin' => 'VIN',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'plate.regex' => 'La placa solo puede contener letras y números; los espacios y guiones se eliminan.',
            'year.between' => 'El año debe estar entre :min y :max.',
            'mileage.min' => 'El kilometraje no puede ser negativo.',
            'mileage.max' => 'El kilometraje no puede ser mayor que :max.',
            'vin.regex' => 'El VIN solo puede contener números y letras, excepto I, O y Q.',
        ];
    }
}
