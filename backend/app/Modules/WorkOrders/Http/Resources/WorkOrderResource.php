<?php

namespace App\Modules\WorkOrders\Http\Resources;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Http\Request;

/**
 * Detalle de una orden: lo del listado más diagnóstico, notas, creador y
 * líneas. También dice qué se puede hacer con ella según su estado, para
 * que la interfaz no repita las reglas de WorkOrderStatus. Los cambios de
 * estado se filtran además por los permisos de quien pregunta: la interfaz
 * muestra solo los botones que esa persona puede usar.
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
            'allowed_transitions' => array_values(array_map(
                fn (WorkOrderStatus $status): string => $status->value,
                array_filter(
                    $this->status->allowedTransitions(),
                    fn (WorkOrderStatus $status): bool => $request->user()?->hasPermission($status->permissionToMoveHere()) ?? false,
                ),
            )),
            'editable' => ! $this->status->isFinal(),
            'items_editable' => $this->status->allowsItemChanges(),
        ];
    }
}
