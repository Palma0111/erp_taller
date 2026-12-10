<?php

namespace App\Modules\Inventory\Http\Resources;

use App\Modules\Inventory\Models\Product;
use App\Shared\Support\Decimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Montos y cantidades van como texto con 2 decimales ("24.99"). low_stock
 * dice si la existencia está en el mínimo o por debajo, para que la
 * interfaz no repita la regla.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'unit' => $this->unit,
            'cost' => $this->cost,
            'price' => $this->price,
            'min_stock' => $this->min_stock,
            'stock' => $this->stock,
            'low_stock' => Decimal::compare($this->stock, $this->min_stock) <= 0,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
