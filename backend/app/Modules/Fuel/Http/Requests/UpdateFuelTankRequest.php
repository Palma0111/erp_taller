<?php

namespace App\Modules\Fuel\Http\Requests;

/**
 * PUT reemplaza el tanque completo: la existencia mínima que no se envía
 * vuelve a 0. is_active es obligatorio, para que omitirlo no reactive un
 * tanque sin querer.
 */
class UpdateFuelTankRequest extends StoreFuelTankRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->has('min_stock')) {
            $this->merge(['min_stock' => 0]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'min_stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'lte:capacity'],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
