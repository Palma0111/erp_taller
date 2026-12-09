<?php

namespace App\Modules\WorkOrders\Http\Resources;

use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Los montos van como texto con 2 decimales ("24.99"): un número JSON se
 * vuelve flotante en JavaScript y pierde exactitud.
 *
 * @mixin WorkOrderItem
 */
class WorkOrderItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'description' => $this->description,
            'quantity' => $this->quantity,
            'unit_price' => $this->unit_price,
            'subtotal' => $this->subtotal(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
