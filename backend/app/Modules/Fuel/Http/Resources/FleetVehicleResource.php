<?php

namespace App\Modules\Fuel\Http\Resources;

use App\Modules\Fuel\Models\FleetVehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vehículo de la flota. Los galones van como texto con 3 decimales y el
 * rendimiento con 2. tank_capacity es la capacidad que vale: la del proveedor
 * y, si no la trae, la propia del ERP (tank_capacity_source dice cuál).
 *
 * El conductor y el expediente del taller van si se cargaron.
 *
 * @mixin FleetVehicle
 */
class FleetVehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'external_id' => $this->external_id,
            'plate' => $this->plate,
            'brand' => $this->brand,
            'model' => $this->model,
            'year' => $this->year,
            'fuel_type' => $this->fuel_type->value,
            'fuel_type_label' => $this->fuel_type->label(),
            'odometer' => $this->odometer,
            'driver_external_id' => $this->driver_external_id,
            'driver' => $this->whenLoaded('driver', fn () => $this->driver === null ? null : [
                'id' => $this->driver->id,
                'external_id' => $this->driver->external_id,
                'name' => $this->driver->name,
                'is_active' => $this->driver->is_active,
            ]),
            'provider_tank_capacity' => $this->provider_tank_capacity,
            'local_tank_capacity' => $this->local_tank_capacity,
            'tank_capacity' => $this->tankCapacity(),
            'tank_capacity_source' => $this->tankCapacitySource(),
            'expected_km_per_gallon' => $this->expected_km_per_gallon,
            'workshop_vehicle' => $this->whenLoaded('workshopVehicle', fn () => $this->workshopVehicle === null ? null : [
                'id' => $this->workshopVehicle->id,
                'plate' => $this->workshopVehicle->plate,
            ]),
            'is_active' => $this->is_active,
            'synced_at' => $this->synced_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
