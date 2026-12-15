<?php

namespace App\Modules\Fuel\Repositories;

use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelDispatch;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Acceso a datos de los despachos. No contiene reglas de negocio.
 */
class FuelDispatchRepository
{
    /** Lo que muestra un despacho. */
    private const RELATIONS = ['tank', 'fleetVehicle', 'driver', 'dispatcher', 'voider'];

    /**
     * Del más reciente al más antiguo. Las fechas ya vienen como instantes:
     * desde (incluido) y hasta (excluido). voided: true, solo anulados;
     * false, solo vigentes; null, todos.
     *
     * @return LengthAwarePaginator<int, FuelDispatch>
     */
    public function paginate(
        int $perPage,
        ?CarbonInterface $from = null,
        ?CarbonInterface $until = null,
        ?int $fleetVehicleId = null,
        ?int $driverId = null,
        ?int $tankId = null,
        ?bool $voided = null,
    ): LengthAwarePaginator {
        return FuelDispatch::query()
            ->with(self::RELATIONS)
            ->when($from !== null, fn (Builder $query) => $query->where('dispatched_at', '>=', $this->utc($from)))
            ->when($until !== null, fn (Builder $query) => $query->where('dispatched_at', '<', $this->utc($until)))
            ->when($fleetVehicleId !== null, fn (Builder $query) => $query->where('fleet_vehicle_id', $fleetVehicleId))
            ->when($driverId !== null, fn (Builder $query) => $query->where('driver_id', $driverId))
            ->when($tankId !== null, fn (Builder $query) => $query->where('fuel_tank_id', $tankId))
            ->when($voided === true, fn (Builder $query) => $query->whereNotNull('voided_at'))
            ->when($voided === false, fn (Builder $query) => $query->whereNull('voided_at'))
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function find(int $id): ?FuelDispatch
    {
        return FuelDispatch::query()->with(self::RELATIONS)->find($id);
    }

    /** Bloquea el despacho hasta que termine la transacción, para no anularlo dos veces. */
    public function findForUpdate(int $id): ?FuelDispatch
    {
        return FuelDispatch::query()->lockForUpdate()->find($id);
    }

    /**
     * Bloquea el vehículo: dos despachos simultáneos al mismo vehículo se
     * esperan, y el segundo ve el kilometraje del primero.
     */
    public function findVehicleForUpdate(int $id): ?FleetVehicle
    {
        return FleetVehicle::query()->lockForUpdate()->find($id);
    }

    public function findDriver(int $id): ?Driver
    {
        return Driver::query()->find($id);
    }

    /** El último despacho vigente del vehículo: de él salen el kilometraje y la distancia. */
    public function lastActiveForVehicle(int $fleetVehicleId): ?FuelDispatch
    {
        return FuelDispatch::query()
            ->where('fleet_vehicle_id', $fleetVehicleId)
            ->whereNull('voided_at')
            ->orderByDesc('dispatched_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): FuelDispatch
    {
        return FuelDispatch::query()->create($attributes);
    }

    public function markVoided(FuelDispatch $dispatch, int $userId, string $reason, CarbonInterface $at): void
    {
        $dispatch->forceFill(['voided_at' => $at, 'voided_by' => $userId, 'void_reason' => $reason])->save();
    }

    private function utc(CarbonInterface $moment): CarbonInterface
    {
        return $moment->toImmutable()->setTimezone(config('app.timezone'));
    }
}
