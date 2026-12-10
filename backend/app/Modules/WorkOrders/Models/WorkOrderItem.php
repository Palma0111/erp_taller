<?php

namespace App\Modules\WorkOrders\Models;

use App\Modules\Inventory\Models\Product;
use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Shared\Support\Decimal;
use Database\Factories\WorkOrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Línea de una OT: mano de obra o repuesto. Cantidad y precio se leen como
 * texto con 2 decimales ("1.50"), igual que en la base, para no perder
 * precisión con flotantes. Un repuesto puede venir del catálogo (product_id)
 * o ser una pieza comprada para ese vehículo, sin producto.
 */
#[Fillable(['work_order_id', 'type', 'product_id', 'description', 'quantity', 'unit_price'])]
#[UseFactory(WorkOrderItemFactory::class)]
class WorkOrderItem extends Model
{
    /** @use HasFactory<WorkOrderItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'work_order_id' => 'integer',
            'type' => WorkOrderItemType::class,
            'product_id' => 'integer',
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
        ];
    }

    /** Cantidad × precio unitario, redondeado a 2 decimales. */
    public function subtotal(): string
    {
        return Decimal::multiply($this->quantity, $this->unit_price);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * Producto del catálogo; vacío en la mano de obra y en los repuestos fuera
     * del catálogo.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
