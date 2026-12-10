<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;
use App\Shared\Support\Decimal;

/**
 * Conteo físico: la existencia contada y el motivo de la diferencia.
 */
class AdjustStockRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'counted_stock' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.StoreProductRequest::MAX_QUANTITY],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'counted_stock' => 'existencia contada',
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
            'counted_stock.decimal' => 'La existencia contada puede tener como máximo 2 decimales.',
        ];
    }

    public function countedStock(): string
    {
        return Decimal::normalize($this->validated('counted_stock'));
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
