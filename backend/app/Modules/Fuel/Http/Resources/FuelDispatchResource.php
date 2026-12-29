<?php

namespace App\Modules\Fuel\Http\Resources;

use App\Modules\Auth\Enums\Permission;
use App\Modules\Fuel\Models\FuelDispatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un despacho. Galones con 3 decimales y dinero con 4, como texto. distance y
 * km_per_gallon salen del despacho anterior del vehículo (vacíos en el
 * primero). voidable dice si todavía se puede anular: vigente y del día, en la
 * zona horaria del taller; el permiso lo revisa la ruta. El dinero va en null
 * para quien no tiene fuel.costs. reading_issues: las lecturas para revisar
 * (FuelDispatch::readingIssues()).
 *
 * @mixin FuelDispatch
 */
class FuelDispatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesCosts = $request->user()->can(Permission::FuelCosts->value);

        return [
            'id' => $this->id,
            'tank' => $this->whenLoaded('tank', fn () => [
                'id' => $this->tank->id,
                'name' => $this->tank->name,
                'fuel_type' => $this->tank->fuel_type->value,
            ]),
            'fleet_vehicle' => $this->whenLoaded('fleetVehicle', fn () => [
                'id' => $this->fleetVehicle->id,
                'plate' => $this->fleetVehicle->plate,
                'brand' => $this->fleetVehicle->brand,
                'model' => $this->fleetVehicle->model,
            ]),
            'driver' => $this->whenLoaded('driver', fn () => [
                'id' => $this->driver->id,
                'name' => $this->driver->name,
            ]),
            'gallons' => $this->gallons,
            'odometer' => $this->odometer,
            'distance' => $this->distance,
            'km_per_gallon' => $this->km_per_gallon,
            'meter_start' => $this->meter_start,
            'meter_end' => $this->meter_end,
            'reading_issues' => $this->readingIssues(),
            'unit_cost' => $seesCosts ? $this->unit_cost : null,
            'total' => $seesCosts ? $this->total : null,
            'source' => $this->source->value,
            'source_label' => $this->source->label(),
            'external_ref' => $this->external_ref,
            'dispatched_by' => $this->whenLoaded('dispatcher', fn () => [
                'id' => $this->dispatcher->id,
                'name' => $this->dispatcher->name,
            ]),
            'dispatched_at' => $this->dispatched_at->toIso8601String(),
            'is_voided' => $this->isVoided(),
            'voidable' => ! $this->isVoided() && $this->isWithinVoidWindow(),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'voided_by' => $this->whenLoaded('voider', fn () => $this->voider === null ? null : [
                'id' => $this->voider->id,
                'name' => $this->voider->name,
            ]),
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
