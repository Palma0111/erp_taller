<?php

namespace App\Modules\WorkOrders\Http\Resources;

use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Orden en un listado: sin sus líneas, pero con el vehículo de la flota, el
 * conductor que lo traía y el total. El total es texto con 2 decimales
 * ("24.99"), igual que los montos de las líneas.
 *
 * @mixin WorkOrder
 */
class WorkOrderSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'folio' => $this->folio(),
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'fleet_vehicle_id' => $this->fleet_vehicle_id,
            'driver_id' => $this->driver_id,
            'vehicle' => $this->whenLoaded('vehicle', fn () => [
                'id' => $this->vehicle->id,
                'plate' => $this->vehicle->plate,
                'brand' => $this->vehicle->brand,
                'model' => $this->vehicle->model,
            ]),
            // El conductor al abrir la orden; null si el vehículo no tenía.
            'driver' => $this->whenLoaded('driver', fn () => $this->driver === null ? null : [
                'id' => $this->driver->id,
                'name' => $this->driver->name,
                'license_number' => $this->driver->license_number,
            ]),
            'mileage_in' => $this->mileage_in,
            'reported_issue' => $this->reported_issue,
            'total' => $this->total(),
            'promised_at' => $this->promised_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
