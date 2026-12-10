<?php

namespace App\Modules\Inventory\Http\Requests;

/**
 * PUT reemplaza el producto completo: un campo opcional que no se envía
 * vuelve a su valor por defecto. is_active es obligatorio, para que omitirlo
 * no reactive un producto sin querer.
 */
class UpdateProductRequest extends StoreProductRequest
{
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        if (! $this->has('description')) {
            $this->merge(['description' => null]);
        }

        if (! $this->has('min_stock')) {
            $this->merge(['min_stock' => 0]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'min_stock' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_QUANTITY],
            'is_active' => ['required', 'boolean'],
        ];
    }
}
