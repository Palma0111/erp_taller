<?php

namespace App\Modules\WorkOrders\Http\Resources;

use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Http\Request;

/**
 * Detalle de una orden: lo del listado más diagnóstico, notas, creador y
 * líneas.
 *
 * @mixin WorkOrder
 */
class WorkOrderResource extends WorkOrderSummaryResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'diagnosis' => $this->diagnosis,
            'notes' => $this->notes,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'items' => WorkOrderItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
