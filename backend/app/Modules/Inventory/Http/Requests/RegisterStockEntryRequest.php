<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use App\Shared\Support\Decimal;

/**
 * Llegada de piezas: cantidad, costo unitario y una nota opcional
 * (proveedor, factura).
 */
class RegisterStockEntryRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.StoreProductRequest::MAX_QUANTITY],
            'unit_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.StoreProductRequest::MAX_PRICE],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'quantity' => 'cantidad',
            'unit_cost' => 'costo unitario',
            'note' => 'nota',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'quantity.decimal' => 'La cantidad puede tener como máximo 2 decimales.',
            'unit_cost.decimal' => 'El costo unitario puede tener como máximo 2 decimales.',
        ];
    }

    public function quantity(): string
    {
        return Decimal::normalize($this->validated('quantity'));
    }

    public function unitCost(): string
    {
        return Decimal::normalize($this->validated('unit_cost'));
    }

    public function note(): ?string
    {
        $note = trim((string) $this->validated('note', ''));

        return $note === '' ? null : $note;
    }
}
