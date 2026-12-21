<?php

namespace App\Modules\Fuel\Models;

use App\Modules\Fuel\Enums\FuelType;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Shared\Support\PlateNormalizer;
use Database\Factories\FleetVehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Vehículo de la flota copiado del proveedor.
 *
 * Solo los datos propios del ERP (capacidad local del tanque y rendimiento
 * esperado) se asignan en masa; los del proveedor los escribe únicamente la
 * sincronización. Galones con 3 decimales y km/gal con 2, como texto.
 */
#[Fillable(['local_tank_capacity', 'expected_km_per_gallon'])]
#[UseFactory(FleetVehicleFactory::class)]
class FleetVehicle extends Model
{
    /** @use HasFactory<FleetVehicleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'fuel_type' => FuelType::class,
            'provider_tank_capacity' => 'decimal:3',
            'odometer' => 'integer',
            'local_tank_capacity' => 'decimal:3',
            'expected_km_per_gallon' => 'decimal:2',
            'synced_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Driver, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * Órdenes de trabajo del taller sobre este vehículo.
     *
     * @return HasMany<WorkOrder, $this>
     */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    /** Capacidad del tanque que vale: la del proveedor y, si no la trae, la propia. */
    public function tankCapacity(): ?string
    {
        return $this->provider_tank_capacity ?? $this->local_tank_capacity;
    }

    /** De dónde sale tankCapacity(): provider, local o null si no hay ninguna. */
    public function tankCapacitySource(): ?string
    {
        return match (true) {
            $this->provider_tank_capacity !== null => 'provider',
            $this->local_tank_capacity !== null => 'local',
            default => null,
        };
    }

    /**
     * La placa se guarda normalizada (PlateNormalizer).
     *
     * @return Attribute<string, string>
     */
    protected function plate(): Attribute
    {
        return Attribute::set(fn (string $value): string => PlateNormalizer::normalize($value));
    }
}
