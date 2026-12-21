<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use App\Shared\Support\PlateNormalizer;

/**
 * Busca un vehículo de la flota por su placa exacta, escrita como sea.
 */
class SearchFleetVehicleRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->query('plate'))) {
            $this->merge(['plate' => PlateNormalizer::normalize($this->query('plate'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'plate' => ['bail', 'required', 'string', 'max:15', 'regex:/^[A-Z0-9]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['plate' => 'placa'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'plate.regex' => 'La placa solo puede contener letras y números; los espacios y guiones se eliminan.',
        ];
    }

    public function plate(): string
    {
        return $this->validated('plate');
    }
}
