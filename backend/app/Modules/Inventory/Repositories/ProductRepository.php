<?php

namespace App\Modules\Inventory\Repositories;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\Eloquent\Collection;

/**
 * Acceso a datos de productos y sus movimientos. No contiene reglas de negocio.
 */
class ProductRepository
{
    /**
     * Lee el producto y bloquea su fila hasta que termine la transacción, para
     * que dos movimientos simultáneos no partan de la misma existencia.
     */
    public function findForUpdate(int $id): ?Product
    {
        return Product::query()->lockForUpdate()->find($id);
    }

    /**
     * Bloquea varios productos siempre en orden de id. Si dos transacciones
     * bloquean los mismos productos en el mismo orden, una espera a la otra
     * en lugar de quedar bloqueadas entre sí.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Product>
     */
    public function lockMany(array $ids): Collection
    {
        return Product::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
    }

    /**
     * Guarda la existencia y, si se indica, el costo. Son columnas que no se
     * asignan en masa: solo se cambian aquí, junto con su movimiento.
     */
    public function saveStock(Product $product, string $stock, ?string $cost = null): void
    {
        $product->forceFill(array_filter(
            ['stock' => $stock, 'cost' => $cost],
            fn (?string $value): bool => $value !== null,
        ))->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createMovement(Product $product, array $attributes): StockMovement
    {
        return $product->movements()->create($attributes);
    }
}
