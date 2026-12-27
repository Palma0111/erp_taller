<?php

namespace App\Modules\Fuel\Http\Resources;

use App\Modules\Auth\Enums\Permission;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Support\FuelDecimal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Galones como texto con 3 decimales y dinero con 4. La interfaz recibe ya
 * calculado cuánto cabe (free_capacity), si está en el mínimo (low_stock), lo
 * que vale lo que hay (stock_value) y si el combustible se puede cambiar
 * (fuel_type_locked: ya tiene movimientos), para no repetir las reglas. El
 * dinero va en null para quien no tiene fuel.costs.
 *
 * @mixin FuelTank
 */
class FuelTankResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesCosts = $request->user()->can(Permission::FuelCosts->value);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'fuel_type' => $this->fuel_type->value,
            'fuel_type_label' => $this->fuel_type->label(),
            'capacity' => $this->capacity,
            'min_stock' => $this->min_stock,
            'stock' => $this->stock,
            'free_capacity' => FuelDecimal::subtractGallons($this->capacity, $this->stock),
            'low_stock' => $this->isLowStock(),
            'average_cost' => $seesCosts ? $this->average_cost : null,
            'stock_value' => $seesCosts ? FuelDecimal::total($this->stock, $this->average_cost) : null,
            'fuel_type_locked' => (bool) ($this->movements_exists ?? $this->movements()->exists()),
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
