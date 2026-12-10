<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Support\ProductCodeNormalizer;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Repuesto del catálogo. Montos y cantidades se leen como texto con 2
 * decimales ("24.99"), igual que en las órdenes.
 *
 * La existencia (stock) no se asigna en masa: solo la cambia el servicio de
 * inventario, en la misma transacción que registra su movimiento.
 */
#[Fillable(['code', 'name', 'description', 'unit', 'cost', 'price', 'min_stock', 'is_active'])]
#[UseFactory(ProductFactory::class)]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost' => 'decimal:2',
            'price' => 'decimal:2',
            'min_stock' => 'decimal:2',
            'stock' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * Líneas de orden que usaron este producto.
     *
     * @return HasMany<WorkOrderItem, $this>
     */
    public function workOrderItems(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class);
    }

    /**
     * El código se guarda siempre normalizado, venga de la API, un seeder o Tinker.
     *
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::set(fn (string $value): string => ProductCodeNormalizer::normalize($value));
    }
}
