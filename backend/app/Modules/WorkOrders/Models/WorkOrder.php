<?php

namespace App\Modules\WorkOrders\Models;

use App\Models\User;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Shared\Support\Decimal;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Orden de trabajo (OT) sobre un vehículo de la flota. Guarda al conductor
 * que lo traía al abrirla, aunque después la API le asigne otro. Nunca se
 * borra: se cancela.
 */
#[Fillable([
    'fleet_vehicle_id', 'driver_id', 'created_by', 'status', 'mileage_in',
    'reported_issue', 'diagnosis', 'notes',
    'promised_at', 'started_at', 'completed_at', 'delivered_at', 'cancelled_at',
])]
#[UseFactory(WorkOrderFactory::class)]
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fleet_vehicle_id' => 'integer',
            'driver_id' => 'integer',
            'created_by' => 'integer',
            'status' => WorkOrderStatus::class,
            'mileage_in' => 'integer',
            'promised_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Suma de los subtotales de las líneas, cada uno ya redondeado a 2
     * decimales: así el total coincide con la suma de lo que se muestra.
     * No se guarda; carga las líneas si aún no están cargadas.
     */
    public function total(): string
    {
        return Decimal::sum($this->items->map(fn (WorkOrderItem $item): string => $item->subtotal()));
    }

    /** Folio para mostrar: OT-000123. Sale del id; no se guarda. */
    public function folio(): string
    {
        return sprintf('OT-%06d', $this->id);
    }

    /**
     * @return BelongsTo<FleetVehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    /**
     * El conductor del vehículo cuando se abrió la orden; null si no tenía.
     *
     * @return BelongsTo<Driver, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Líneas en el orden en que se agregaron.
     *
     * @return HasMany<WorkOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class)->orderBy('id');
    }
}
