<?php

namespace App\Modules\Fuel\Models;

use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conductor copiado del proveedor de la flota. Todos sus datos vienen del
 * proveedor: no se asignan en masa, solo los escribe la sincronización.
 */
#[UseFactory(DriverFactory::class)]
class Driver extends Model
{
    /** @use HasFactory<DriverFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'synced_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Vehículos que lo tienen asignado.
     *
     * @return HasMany<FleetVehicle, $this>
     */
    public function vehicles(): HasMany
    {
        return $this->hasMany(FleetVehicle::class);
    }
}
