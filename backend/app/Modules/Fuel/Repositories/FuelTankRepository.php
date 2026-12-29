<?php

namespace App\Modules\Fuel\Repositories;

use App\Modules\Fuel\Enums\FuelMovementType;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\FuelMovement;
use App\Modules\Fuel\Models\FuelTank;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Acceso a datos de los tanques y sus movimientos. No contiene reglas de negocio.
 */
class FuelTankRepository
{
    /**
     * Por nombre. Busca sin distinguir mayúsculas ni tildes (intercalación
     * utf8mb4_unicode_ci). Sin includeInactive, solo los activos;
     * con onlyLowStock, solo los que están en su mínimo o por debajo.
     *
     * @return LengthAwarePaginator<int, FuelTank>
     */
    public function paginate(int $perPage, ?string $search = null, ?FuelType $fuelType = null, bool $includeInactive = false, bool $onlyLowStock = false): LengthAwarePaginator
    {
        return FuelTank::query()
            ->withExists('movements')
            ->when($search !== null, fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes((string) $search, '\\%_').'%'))
            ->when($fuelType !== null, fn (Builder $query) => $query->where('fuel_type', $fuelType))
            ->when(! $includeInactive, fn (Builder $query) => $query->where('is_active', true))
            ->when($onlyLowStock, $this->whereLowStock(...))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Los activos, por nombre. Una empresa tiene pocos tanques: van todos.
     *
     * @return Collection<int, FuelTank>
     */
    public function allActive(): Collection
    {
        return FuelTank::query()->where('is_active', true)->orderBy('name')->orderBy('id')->get();
    }

    public function find(int $id): ?FuelTank
    {
        return FuelTank::query()->withExists('movements')->find($id);
    }

    /**
     * Lee el tanque y bloquea su fila hasta que termine la transacción, para
     * que dos movimientos simultáneos no partan de la misma existencia.
     */
    public function findForUpdate(int $id): ?FuelTank
    {
        return FuelTank::query()->lockForUpdate()->find($id);
    }

    public function nameExists(string $name, ?int $exceptId = null): bool
    {
        return FuelTank::query()
            ->where('name', $name)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function hasMovements(FuelTank $tank): bool
    {
        return $tank->movements()->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): FuelTank
    {
        return FuelTank::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(FuelTank $tank, array $attributes): FuelTank
    {
        $tank->update($attributes);

        return $tank;
    }

    /**
     * Guarda la existencia y el costo promedio. Son columnas que no se asignan
     * en masa: solo se cambian aquí, junto con su movimiento.
     */
    public function saveStock(FuelTank $tank, string $stock, string $averageCost): void
    {
        $tank->forceFill(['stock' => $stock, 'average_cost' => $averageCost])->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createMovement(FuelTank $tank, array $attributes): FuelMovement
    {
        return $tank->movements()->create($attributes);
    }

    /**
     * Del más reciente al más antiguo, con quién lo registró. Con type, solo los de ese tipo.
     *
     * @return LengthAwarePaginator<int, FuelMovement>
     */
    public function paginateMovements(FuelTank $tank, int $perPage, ?FuelMovementType $type = null): LengthAwarePaginator
    {
        return $tank->movements()
            ->with('creator')
            ->when($type !== null, fn (Builder $query) => $query->where('type', $type))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * La misma regla que FuelTank::isLowStock().
     *
     * @param  Builder<FuelTank>  $query
     */
    private function whereLowStock(Builder $query): void
    {
        $query->where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock');
    }
}
