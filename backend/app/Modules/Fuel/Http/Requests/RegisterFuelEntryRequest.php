<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Support\FuelDecimal;
use App\Shared\Http\Requests\ApiFormRequest;

/**
 * Llega combustible: galones (hasta 3 decimales), costo por galón (hasta 4) y,
 * opcionales, el proveedor y el número de factura.
 */
class RegisterFuelEntryRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'gallons' => ['bail', 'required', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.StoreFuelTankRequest::MAX_GALLONS],
            'unit_cost' => ['required', 'numeric', 'decimal:0,4', 'min:0', 'max:'.StoreFuelTankRequest::MAX_UNIT_COST],
            'supplier' => ['nullable', 'string', 'max:150'],
            'invoice_number' => ['nullable', 'string', 'max:50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'gallons' => 'galones',
            'unit_cost' => 'costo por galón',
            'supplier' => 'proveedor',
            'invoice_number' => 'número de factura',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'gallons.gt' => 'Los galones deben ser más que 0.',
            'gallons.decimal' => 'Los galones pueden tener como máximo 3 decimales.',
            'unit_cost.decimal' => 'El costo por galón puede tener como máximo 4 decimales.',
        ];
    }

    public function gallons(): string
    {
        return FuelDecimal::gallons($this->validated('gallons'));
    }

    public function unitCost(): string
    {
        return FuelDecimal::money($this->validated('unit_cost'));
    }

    public function supplier(): ?string
    {
        return $this->text('supplier');
    }

    public function invoiceNumber(): ?string
    {
        return $this->text('invoice_number');
    }

    private function text(string $field): ?string
    {
        $value = trim((string) $this->validated($field, ''));

        return $value === '' ? null : $value;
    }
}
