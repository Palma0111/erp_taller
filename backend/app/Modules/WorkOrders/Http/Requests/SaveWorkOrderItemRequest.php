<?php

namespace App\Modules\WorkOrders\Http\Requests;

use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * Crear y reemplazar (PUT) una línea usan las mismas reglas: la línea se
 * envía completa. Cantidad y precio admiten número o texto, con hasta 2
 * decimales y dentro de lo que cabe en sus columnas DECIMAL.
 *
 * Con product_id, la descripción y el precio son opcionales: si faltan,
 * salen del producto. En el PUT, omitir product_id conserva el producto de
 * la línea; como aquí no se sabe cuál es, entonces van descripción y precio.
 *
 * El tipo es siempre repuesto, salvo al editar una línea de mano de obra
 * anterior, que puede seguir siéndolo.
 */
class SaveWorkOrderItemRequest extends ApiFormRequest
{
    /** DECIMAL(10,2). Una cantidad en cero no tiene sentido: se quita la línea. */
    public const MAX_QUANTITY = '99999999.99';

    /** DECIMAL(12,2). Un precio en cero sí: trabajos en garantía o cortesía. */
    public const MAX_UNIT_PRICE = '9999999999.99';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(WorkOrderItemType::class)->only($this->allowedTypes())],
            'product_id' => ['sometimes', 'nullable', 'integer', 'exists:products,id'],
            'description' => ['required_without:product_id', 'nullable', 'string', 'max:255'],
            'quantity' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.self::MAX_QUANTITY],
            'unit_price' => ['required_without:product_id', 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:'.self::MAX_UNIT_PRICE],
        ];
    }

    /**
     * @return list<WorkOrderItemType>
     */
    private function allowedTypes(): array
    {
        $item = $this->route('item');
        $isLabor = $item !== null && WorkOrderItem::query()
            ->whereKey($item)
            ->where('type', WorkOrderItemType::Labor)
            ->exists();

        return $isLabor ? WorkOrderItemType::cases() : [WorkOrderItemType::Part];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => 'tipo',
            'product_id' => 'producto',
            'description' => 'descripción',
            'quantity' => 'cantidad',
            'unit_price' => 'precio unitario',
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
            'unit_price.decimal' => 'El precio unitario puede tener como máximo 2 decimales.',
        ];
    }
}
