<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Database\Factories\StockMovementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Movimiento de inventario: suma o resta existencia (quantity con signo) y
 * guarda la que dejó. Es historial: no se edita ni se borra, y un error se
 * corrige con otro movimiento. El modelo lo impide; una consulta directa a la
 * base no pasa por aquí.
 */
#[Fillable([
    'product_id', 'type', 'quantity', 'stock_after', 'unit_cost',
    'work_order_id', 'work_order_item_id', 'created_by', 'reason',
])]
#[UseFactory(StockMovementFactory::class)]
class StockMovement extends Model
{
    /** @use HasFactory<StockMovementFactory> */
    use HasFactory;

    /** Solo tiene created_at. */
    public const UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Un movimiento de inventario no se edita; registra otro que lo corrija.');
        });

        static::deleting(function (): never {
            throw new LogicException('Un movimiento de inventario no se borra; registra otro que lo corrija.');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'type' => StockMovementType::class,
            'quantity' => 'decimal:2',
            'stock_after' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'work_order_id' => 'integer',
            'work_order_item_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * Vacía si la línea se quitó de la orden.
     *
     * @return BelongsTo<WorkOrderItem, $this>
     */
    public function workOrderItem(): BelongsTo
    {
        return $this->belongsTo(WorkOrderItem::class);
    }
}
