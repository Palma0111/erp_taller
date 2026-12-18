<?php

namespace App\Modules\Fuel\Http\Resources;

use App\Modules\Auth\Enums\Permission;
use App\Modules\Fuel\Models\FuelMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un movimiento del historial. quantity y total llevan signo: positivos si
 * entró combustible, negativos si salió. stock_after y average_cost_after son
 * la existencia y el costo promedio que quedaron. El dinero va en null para
 * quien no tiene fuel.costs.
 *
 * @mixin FuelMovement
 */
class FuelMovementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesCosts = $request->user()->can(Permission::FuelCosts->value);

        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'quantity' => $this->quantity,
            'unit_cost' => $seesCosts ? $this->unit_cost : null,
            'total' => $seesCosts ? $this->total : null,
            'stock_after' => $this->stock_after,
            'average_cost_after' => $seesCosts ? $this->average_cost_after : null,
            'supplier' => $this->supplier,
            'invoice_number' => $this->invoice_number,
            'reason' => $this->reason,
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
