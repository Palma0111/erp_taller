<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Support\FuelDecimal;
use App\Shared\Http\Requests\ApiFormRequest;

/**
 * Medición del tanque: la existencia medida (hasta 3 decimales) y el motivo
 * de la diferencia, obligatorio.
 */
class AdjustFuelStockRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'measured_stock' => ['required', 'numeric', 'decimal:0,3', 'min:0', 'max:'.StoreFuelTankRequest::MAX_GALLONS],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'measured_stock' => 'existencia medida',
            'reason' => 'motivo',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'measured_stock.decimal' => 'La existencia medida puede tener como máximo 3 decimales.',
        ];
    }

    public function measuredStock(): string
    {
        return FuelDecimal::gallons($this->validated('measured_stock'));
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
