<?php

namespace App\Modules\Inventory\Repositories;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Acceso a datos de productos y sus movimientos. No contiene reglas de negocio.
 */
class ProductRepository
{
    /**
     * Por nombre. Busca en código y nombre sin distinguir mayúsculas ni tildes
     * (intercalación utf8mb4_unicode_ci). Sin includeInactive, solo activos.
     *
     * @return LengthAwarePaginator<int, Product>
     */
    public function paginate(int $perPage, ?string $search = null, bool $lowStock = false, bool $includeInactive = false): LengthAwarePaginator
    {
        return Product::query()
            ->when($search !== null, function (Builder $query) use ($search): void {
                $term = '%'.addcslashes((string) $search, '\\%_').'%';
                $query->where(fn (Builder $query) => $query->where('code', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->when($lowStock, fn (Builder $query) => $this->whereLowStock($query))
            ->when(! $includeInactive, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /** Productos activos en su mínimo o por debajo: los mismos que lista low_stock. */
    public function countActiveLowStock(): int
    {
        return $this->whereLowStock(Product::query())->where('is_active', true)->count();
    }

    /**
     * En su mínimo o por debajo.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private function whereLowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock', '<=', 'min_stock');
    }

    public function find(int $id): ?Product
    {
        return Product::query()->find($id);
    }

    public function codeExists(string $code, ?int $exceptId = null): bool
    {
        return Product::query()
            ->where('code', $code)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Product
    {
        return Product::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Product $product, array $attributes): Product
    {
        $product->update($attributes);

        return $product;
    }

    /**
     * Del más reciente al más antiguo, con quién lo registró y su orden.
     *
     * @return LengthAwarePaginator<int, StockMovement>
     */
    public function paginateMovements(Product $product, int $perPage): LengthAwarePaginator
    {
        return $product->movements()
            ->with(['creator', 'workOrder'])
            ->orderByDesc('id')
            ->paginate($perPage);
    }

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
