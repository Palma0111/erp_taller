<?php

namespace App\Modules\Fuel\Models;

use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Support\FuelDecimal;
use Database\Factories\FuelTankFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tanque propio de la empresa. Los galones se leen como texto con 3 decimales
 * ("1500.000") y el costo promedio por galón con 4 ("3.8125").
 *
 * La existencia (stock) y el costo promedio (average_cost) no se asignan en
 * masa: solo los cambia FuelStockService, en la misma transacción que
 * registra su movimiento.
 */
#[Fillable(['name', 'fuel_type', 'capacity', 'min_stock', 'is_active'])]
#[UseFactory(FuelTankFactory::class)]
class FuelTank extends Model
{
    /** @use HasFactory<FuelTankFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fuel_type' => FuelType::class,
            'capacity' => 'decimal:3',
            'min_stock' => 'decimal:3',
            'stock' => 'decimal:3',
            'average_cost' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }

    /**
     * En su mínimo o por debajo. Un mínimo de 0 no avisa: el tanque no tiene
     * mínimo. FuelTankRepository aplica la misma regla al filtrar y contar.
     */
    public function isLowStock(): bool
    {
        return FuelDecimal::compareGallons($this->min_stock, '0') > 0
            && FuelDecimal::compareGallons($this->stock, $this->min_stock) <= 0;
    }

    /**
     * @return HasMany<FuelMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(FuelMovement::class);
    }
}
