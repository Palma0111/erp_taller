<?php

namespace App\Modules\Fuel\Services;

use App\Modules\Fuel\Enums\FuelMovementType;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Exceptions\FuelTankNameTakenException;
use App\Modules\Fuel\Exceptions\FuelTankNotFoundException;
use App\Modules\Fuel\Exceptions\TankFuelTypeLockedException;
use App\Modules\Fuel\Exceptions\TankOverCapacityException;
use App\Modules\Fuel\Models\FuelMovement;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Repositories\FuelTankRepository;
use App\Modules\Fuel\Support\FuelDecimal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de tanques. La existencia y el costo promedio no se editan aquí:
 * los cambia FuelStockService. Los tanques no se borran, se desactivan.
 */
class FuelTankService
{
    /** Lo que se puede guardar de un tanque. */
    private const EDITABLE_FIELDS = ['name', 'fuel_type', 'capacity', 'min_stock', 'is_active'];

    public function __construct(private readonly FuelTankRepository $tanks) {}

    /**
     * @return LengthAwarePaginator<int, FuelTank>
     */
    public function list(int $perPage, ?string $search = null, ?FuelType $fuelType = null, bool $includeInactive = false, bool $onlyLowStock = false): LengthAwarePaginator
    {
        return $this->tanks->paginate($perPage, $search, $fuelType, $includeInactive, $onlyLowStock);
    }

    /**
     * @throws FuelTankNotFoundException
     */
    public function get(int $id): FuelTank
    {
        return $this->tanks->find($id) ?? throw new FuelTankNotFoundException($id);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws FuelTankNameTakenException
     */
    public function create(array $data): FuelTank
    {
        $this->ensureNameIsFree($data['name']);

        $tank = $this->tanks->create($this->editable($data));

        return $this->get($tank->id);
    }

    /**
     * Bloquea el tanque para comparar con su existencia y su historial
     * vigentes: una entrada simultánea no puede colarse entre la revisión y
     * el cambio.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FuelTankNotFoundException
     * @throws FuelTankNameTakenException
     * @throws TankFuelTypeLockedException
     * @throws TankOverCapacityException
     */
    public function update(int $id, array $data): FuelTank
    {
        DB::transaction(function () use ($id, $data): void {
            $tank = $this->tanks->findForUpdate($id) ?? throw new FuelTankNotFoundException($id);
            $this->ensureNameIsFree($data['name'], $tank->id);

            $fuelType = FuelType::from((string) $data['fuel_type']);
            if ($fuelType !== $tank->fuel_type && $this->tanks->hasMovements($tank)) {
                throw new TankFuelTypeLockedException($tank->name);
            }

            $capacity = FuelDecimal::gallons($data['capacity']);
            if (FuelDecimal::compareGallons($capacity, $tank->stock) < 0) {
                throw TankOverCapacityException::forCapacity($tank->name, $capacity, $tank->stock);
            }

            $this->tanks->update($tank, $this->editable($data));
        });

        return $this->get($id);
    }

    /**
     * @return LengthAwarePaginator<int, FuelMovement>
     *
     * @throws FuelTankNotFoundException
     */
    public function movements(int $id, int $perPage, ?FuelMovementType $type = null): LengthAwarePaginator
    {
        return $this->tanks->paginateMovements($this->get($id), $perPage, $type);
    }

    /**
     * La restricción UNIQUE de la base lo garantiza también; aquí se responde
     * con un error claro.
     *
     * @throws FuelTankNameTakenException
     */
    private function ensureNameIsFree(string $name, ?int $exceptId = null): void
    {
        if ($this->tanks->nameExists($name, $exceptId)) {
            throw new FuelTankNameTakenException($name);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function editable(array $data): array
    {
        return array_intersect_key($data, array_flip(self::EDITABLE_FIELDS));
    }
}
