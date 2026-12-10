<?php

namespace App\Modules\Inventory\Http\Requests;

use App\Modules\Inventory\Support\ProductCodeNormalizer;
use App\Shared\Http\Requests\ApiFormRequest;

/**
 * El costo y la existencia no se reciben: los cambian las entradas y los
 * ajustes. Si llegan en el cuerpo, se ignoran.
 */
class StoreProductRequest extends ApiFormRequest
{
    /** DECIMAL(12,2). */
    public const MAX_PRICE = '9999999999.99';

    /** DECIMAL(10,2). */
    public const MAX_QUANTITY = '99999999.99';

    /**
     * El código se valida ya normalizado, igual que se guarda. Conserva los
     * espacios y guiones internos de los códigos de fabricante («90915 YZZD1»).
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => ProductCodeNormalizer::normalize($this->input('code'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['bail', 'required', 'string', 'max:30', 'regex:/^[A-Z0-9]+(?:[ .\/-][A-Z0-9]+)*$/'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', 'string', 'max:20'],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_PRICE],
            'min_stock' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_QUANTITY],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'code' => 'código',
            'name' => 'nombre',
            'description' => 'descripción',
            'unit' => 'unidad',
            'price' => 'precio',
            'min_stock' => 'existencia mínima',
            'is_active' => 'activo',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'code.regex' => 'El código solo puede contener letras y números, separados por un espacio, guion, punto o diagonal.',
            'price.decimal' => 'El precio puede tener como máximo 2 decimales.',
            'min_stock.decimal' => 'La existencia mínima puede tener como máximo 2 decimales.',
        ];
    }
}
