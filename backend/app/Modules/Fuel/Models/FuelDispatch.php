<?php

namespace App\Modules\Fuel\Models;

use App\Models\User;
use App\Modules\Fuel\Enums\FuelDispatchSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Despacho de combustible de un tanque a un vehículo de la flota. Los galones
 * se leen como texto con 3 decimales y el dinero con 4.
 *
 * No se borra, y lo único que cambia después de guardarse es su anulación,
 * una sola vez. El modelo lo impide; una consulta directa a la base no pasa
 * por aquí.
 */
#[Fillable([
    'fuel_tank_id', 'fleet_vehicle_id', 'driver_id', 'gallons', 'odometer', 'distance', 'km_per_gallon',
    'meter_start', 'meter_end', 'unit_cost', 'total', 'source', 'external_ref', 'dispatched_by', 'dispatched_at',
])]
class FuelDispatch extends Model
{
    /** Lo único que se escribe al anular. */
    public const VOID_FIELDS = ['voided_at', 'voided_by', 'void_reason', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (self $dispatch): void {
            $onlyVoid = array_diff(array_keys($dispatch->getDirty()), self::VOID_FIELDS) === [];

            if (! $onlyVoid || $dispatch->getOriginal('voided_at') !== null) {
                throw new LogicException('Un despacho no se edita; si está mal, se anula.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Un despacho no se borra; si está mal, se anula.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fuel_tank_id' => 'integer',
            'fleet_vehicle_id' => 'integer',
            'driver_id' => 'integer',
            'gallons' => 'decimal:3',
            'odometer' => 'integer',
            'distance' => 'integer',
            'km_per_gallon' => 'decimal:2',
            'meter_start' => 'decimal:3',
            'meter_end' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total' => 'decimal:4',
            'source' => FuelDispatchSource::class,
            'dispatched_by' => 'integer',
            'dispatched_at' => 'datetime',
            'voided_at' => 'datetime',
            'voided_by' => 'integer',
        ];
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** Día del despacho en la zona horaria del taller. */
    public function workshopDate(): CarbonImmutable
    {
        return $this->dispatched_at->toImmutable()->setTimezone((string) config('workshop.timezone'))->startOfDay();
    }

    /** Solo se anula el mismo día en que se despachó, en la zona horaria del taller. */
    public function isWithinVoidWindow(): bool
    {
        return $this->workshopDate()->equalTo(CarbonImmutable::now((string) config('workshop.timezone'))->startOfDay());
    }

    /**
     * @return BelongsTo<FuelTank, $this>
     */
    public function tank(): BelongsTo
    {
        return $this->belongsTo(FuelTank::class, 'fuel_tank_id');
    }

    /**
     * @return BelongsTo<FleetVehicle, $this>
     */
    public function fleetVehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class);
    }

    /**
     * @return BelongsTo<Driver, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * El movimiento que sacó los galones y, si se anuló, el que los devolvió.
     *
     * @return HasMany<FuelMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(FuelMovement::class);
    }
}
