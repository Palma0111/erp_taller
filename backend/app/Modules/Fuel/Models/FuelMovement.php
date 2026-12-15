<?php

namespace App\Modules\Fuel\Models;

use App\Models\User;
use App\Modules\Fuel\Enums\FuelMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Movimiento de un tanque: suma o resta galones (quantity con signo), a un
 * costo por galón, con su total en dinero (también con signo), y guarda la
 * existencia y el costo promedio que dejó. Es historial: no se edita ni se
 * borra, y un error se corrige con otro movimiento. El modelo lo impide; una
 * consulta directa a la base no pasa por aquí.
 */
#[Fillable([
    'fuel_tank_id', 'fuel_dispatch_id', 'type', 'quantity', 'unit_cost', 'total', 'stock_after',
    'average_cost_after', 'supplier', 'invoice_number', 'reason', 'created_by',
])]
class FuelMovement extends Model
{
    /** Solo tiene created_at. */
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Un movimiento de combustible no se edita; registra otro que lo corrija.');
        });

        static::deleting(function (): never {
            throw new LogicException('Un movimiento de combustible no se borra; registra otro que lo corrija.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fuel_tank_id' => 'integer',
            'fuel_dispatch_id' => 'integer',
            'type' => FuelMovementType::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total' => 'decimal:4',
            'stock_after' => 'decimal:3',
            'average_cost_after' => 'decimal:4',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<FuelTank, $this>
     */
    public function tank(): BelongsTo
    {
        return $this->belongsTo(FuelTank::class, 'fuel_tank_id');
    }

    /**
     * El despacho de un movimiento `dispatch` o `void`.
     *
     * @return BelongsTo<FuelDispatch, $this>
     */
    public function fuelDispatch(): BelongsTo
    {
        return $this->belongsTo(FuelDispatch::class, 'fuel_dispatch_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
