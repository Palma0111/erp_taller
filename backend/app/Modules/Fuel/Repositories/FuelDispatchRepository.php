<?php

namespace App\Modules\Fuel\Repositories;

use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelDispatch;
use App\Modules\Fuel\Support\FuelDecimal;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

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
     * false, solo vigentes; null, todos. unusualReadings: solo los que tienen
     * lecturas para revisar (FuelDispatch::readingIssues()).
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
        bool $unusualReadings = false,
    ): LengthAwarePaginator {
        return $this->query()
            ->with(self::RELATIONS)
            ->tap(fn (Builder $query) => $this->whereBetweenMoments($query, $from, $until))
            ->when($fleetVehicleId !== null, fn (Builder $query) => $query->where('fuel_dispatches.fleet_vehicle_id', $fleetVehicleId))
            ->when($driverId !== null, fn (Builder $query) => $query->where('fuel_dispatches.driver_id', $driverId))
            ->when($tankId !== null, fn (Builder $query) => $query->where('fuel_dispatches.fuel_tank_id', $tankId))
            ->when($voided === true, fn (Builder $query) => $query->whereNotNull('fuel_dispatches.voided_at'))
            ->when($voided === false, fn (Builder $query) => $query->whereNull('fuel_dispatches.voided_at'))
            ->when($unusualReadings, $this->whereUnusualReadings(...))
            ->orderByDesc('fuel_dispatches.dispatched_at')
            ->orderByDesc('fuel_dispatches.id')
            ->paginate($perPage);
    }

    /**
     * Los últimos despachos, anulados incluidos, con su tanque, vehículo y conductor.
     *
     * @return Collection<int, FuelDispatch>
     */
    public function latest(int $limit): Collection
    {
        return $this->query()
            ->with(['tank', 'fleetVehicle', 'driver'])
            ->orderByDesc('fuel_dispatches.dispatched_at')
            ->orderByDesc('fuel_dispatches.id')
            ->limit($limit)
            ->get();
    }

    /**
     * Despachos vigentes entre dos instantes, y cuántos de ellos registró
     * userId. Galones con 3 decimales.
     *
     * @return array{dispatches: int, gallons: string, mine: array{dispatches: int, gallons: string}}
     */
    public function totalsBetween(CarbonInterface $from, CarbonInterface $until, int $userId): array
    {
        $row = DB::table('fuel_dispatches')
            ->whereNull('voided_at')
            ->where('dispatched_at', '>=', $this->utc($from))
            ->where('dispatched_at', '<', $this->utc($until))
            ->selectRaw('COUNT(*) AS dispatches, COALESCE(SUM(gallons), 0) AS gallons')
            ->selectRaw('COALESCE(SUM(CASE WHEN dispatched_by = ? THEN 1 END), 0) AS mine_dispatches', [$userId])
            ->selectRaw('COALESCE(SUM(CASE WHEN dispatched_by = ? THEN gallons END), 0) AS mine_gallons', [$userId])
            ->first();

        return [
            'dispatches' => (int) $row->dispatches,
            'gallons' => FuelDecimal::gallons($row->gallons),
            'mine' => ['dispatches' => (int) $row->mine_dispatches, 'gallons' => FuelDecimal::gallons($row->mine_gallons)],
        ];
    }

    /** Despachos entre dos instantes con lecturas para revisar. */
    public function countUnusualReadings(CarbonInterface $from, CarbonInterface $until): int
    {
        return $this->query()
            ->tap(fn (Builder $query) => $this->whereBetweenMoments($query, $from, $until))
            ->tap($this->whereUnusualReadings(...))
            ->count();
    }

    public function find(int $id): ?FuelDispatch
    {
        return $this->query()->with(self::RELATIONS)->find($id);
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

    /**
     * Los despachos con las lecturas anteriores con que se revisan:
     * previous_odometer, del despacho vigente anterior del vehículo, y
     * previous_meter_end, del despacho vigente anterior del tanque que tenga
     * medidor. Los anulados no se toman en cuenta, y en ellos quedan en null.
     *
     * @return Builder<FuelDispatch>
     */
    private function query(): Builder
    {
        return FuelDispatch::query()
            ->leftJoinSub($this->previousReadings(), 'readings', 'readings.id', '=', 'fuel_dispatches.id')
            ->select(['fuel_dispatches.*', 'readings.previous_odometer', 'readings.previous_meter_end']);
    }

    private function previousReadings(): QueryBuilder
    {
        return DB::table('fuel_dispatches')
            ->whereNull('voided_at')
            ->select('id')
            ->selectRaw('LAG(odometer) OVER (PARTITION BY fleet_vehicle_id ORDER BY dispatched_at, id) AS previous_odometer')
            // Los despachos con medidor van en su propia partición: el anterior de uno es el último que también lo tuvo.
            ->selectRaw('LAG(meter_end) OVER (PARTITION BY fuel_tank_id, meter_end IS NULL ORDER BY dispatched_at, id) AS previous_meter_end');
    }

    /**
     * La misma regla que FuelDispatch::readingIssues().
     *
     * @param  Builder<FuelDispatch>  $query
     */
    private function whereUnusualReadings(Builder $query): void
    {
        $tolerance = FuelDecimal::gallons((string) config('fuel.meter_tolerance'));
        $maxDistance = (int) config('fuel.max_distance');

        $query->whereNull('fuel_dispatches.voided_at')->where(function (Builder $query) use ($tolerance, $maxDistance): void {
            $query->whereRaw('ABS(fuel_dispatches.meter_end - fuel_dispatches.meter_start - fuel_dispatches.gallons) > ?', [$tolerance])
                ->orWhereRaw('ABS(fuel_dispatches.meter_start - readings.previous_meter_end) > ?', [$tolerance])
                ->orWhereRaw('fuel_dispatches.odometer - COALESCE(readings.previous_odometer, fuel_dispatches.provider_odometer) > ?', [$maxDistance]);
        });
    }

    /**
     * @param  Builder<FuelDispatch>  $query
     */
    private function whereBetweenMoments(Builder $query, ?CarbonInterface $from, ?CarbonInterface $until): void
    {
        $query
            ->when($from !== null, fn (Builder $query) => $query->where('fuel_dispatches.dispatched_at', '>=', $this->utc($from)))
            ->when($until !== null, fn (Builder $query) => $query->where('fuel_dispatches.dispatched_at', '<', $this->utc($until)));
    }

    private function utc(CarbonInterface $moment): CarbonInterface
    {
        return $moment->toImmutable()->setTimezone(config('app.timezone'));
    }
}
