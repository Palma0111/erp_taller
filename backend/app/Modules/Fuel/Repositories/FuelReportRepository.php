<?php

namespace App\Modules\Fuel\Repositories;

use App\Modules\Fuel\Enums\ConsumptionGroup;
use App\Modules\Fuel\Enums\FuelMovementType;
use App\Modules\Fuel\Models\FuelMovement;
use App\Modules\Fuel\Support\ReportPeriod;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Consultas de los reportes de combustible. La base agrupa y suma; cada
 * reporte hace siempre el mismo número de consultas.
 */
class FuelReportRepository
{
    /**
     * Galones y dinero de los despachos vigentes, por vehículo o por
     * conductor, del que más gastó al que menos.
     *
     * @return Collection<int, stdClass>
     */
    public function consumption(ReportPeriod $period, ConsumptionGroup $group): Collection
    {
        [$table, $key, $columns, $name] = match ($group) {
            ConsumptionGroup::Vehicle => ['fleet_vehicles', 'fleet_vehicle_id', ['id', 'plate', 'brand', 'model'], 'plate'],
            ConsumptionGroup::Driver => ['drivers', 'driver_id', ['id', 'name', 'license_number'], 'name'],
        };
        $columns = array_map(fn (string $column): string => "{$table}.{$column}", $columns);

        return DB::table('fuel_dispatches')
            ->join($table, "{$table}.id", '=', "fuel_dispatches.{$key}")
            ->whereNull('fuel_dispatches.voided_at')
            ->where('fuel_dispatches.dispatched_at', '>=', $period->start)
            ->where('fuel_dispatches.dispatched_at', '<', $period->end)
            ->groupBy($columns)
            ->select($columns)
            ->selectRaw('COUNT(*) AS dispatches, SUM(fuel_dispatches.gallons) AS gallons, SUM(fuel_dispatches.total) AS total')
            ->orderByDesc('total')
            ->orderBy("{$table}.{$name}")
            ->orderBy("{$table}.id")
            ->get();
    }

    /**
     * Kilómetros y galones medidos de cada vehículo con despachos vigentes en
     * el período. Los kilómetros salen del odómetro del despacho vigente
     * anterior, aunque sea de antes del período. No se usa la distancia
     * guardada: si el despacho anterior se anuló después, le faltarían los
     * kilómetros de ese tramo. El primer despacho de un vehículo no tiene con
     * qué compararse, y sus galones no cuentan.
     *
     * @return Collection<int, stdClass>
     */
    public function efficiency(ReportPeriod $period): Collection
    {
        $dispatches = DB::table('fuel_dispatches')
            ->select(['fleet_vehicle_id', 'gallons', 'odometer', 'dispatched_at'])
            ->selectRaw('LAG(odometer) OVER (PARTITION BY fleet_vehicle_id ORDER BY dispatched_at, id) AS previous_odometer')
            ->whereNull('voided_at')
            ->where('dispatched_at', '<', $period->end)
            // Sin despachos en el período, el historial del vehículo no hace falta.
            ->whereIn('fleet_vehicle_id', fn (Builder $query) => $query
                ->select('fleet_vehicle_id')
                ->from('fuel_dispatches')
                ->whereNull('voided_at')
                ->where('dispatched_at', '>=', $period->start)
                ->where('dispatched_at', '<', $period->end));

        $columns = ['fleet_vehicles.id', 'plate', 'brand', 'model', 'expected_km_per_gallon'];

        return DB::query()
            ->fromSub($dispatches, 'dispatches')
            ->join('fleet_vehicles', 'fleet_vehicles.id', '=', 'dispatches.fleet_vehicle_id')
            ->where('dispatches.dispatched_at', '>=', $period->start)
            ->groupBy($columns)
            ->select($columns)
            ->selectRaw('COUNT(*) AS dispatches')
            ->selectRaw('SUM(CASE WHEN previous_odometer IS NOT NULL THEN dispatches.odometer - previous_odometer END) AS distance')
            ->selectRaw('SUM(CASE WHEN previous_odometer IS NOT NULL THEN gallons END) AS gallons')
            ->orderBy('plate')
            ->orderBy('fleet_vehicles.id')
            ->get();
    }

    /**
     * Lo que movió cada tanque en el período, y su último movimiento antes de
     * empezar (opening_id) y antes de terminar (closing_id). Un tanque sin
     * movimientos hasta el final del período no sale.
     *
     * @return Collection<int, stdClass>
     */
    public function tankMovements(ReportPeriod $period): Collection
    {
        $start = $period->start->toDateTimeString();
        $query = DB::table('fuel_movements')
            ->join('fuel_tanks', 'fuel_tanks.id', '=', 'fuel_movements.fuel_tank_id')
            ->where('fuel_movements.created_at', '<', $period->end)
            ->groupBy('fuel_tanks.id', 'fuel_tanks.name', 'fuel_tanks.fuel_type')
            ->select(['fuel_tanks.id', 'fuel_tanks.name', 'fuel_tanks.fuel_type'])
            ->selectRaw('MAX(CASE WHEN fuel_movements.created_at < ? THEN fuel_movements.id END) AS opening_id', [$start])
            ->selectRaw('MAX(fuel_movements.id) AS closing_id')
            ->orderBy('fuel_tanks.name');

        foreach (FuelMovementType::cases() as $type) {
            $query->selectRaw(
                "SUM(CASE WHEN fuel_movements.created_at >= ? AND fuel_movements.type = ? THEN quantity ELSE 0 END) AS {$type->value}_gallons",
                [$start, $type->value],
            );
        }

        return $query->get();
    }

    /**
     * Existencia que dejó cada movimiento.
     *
     * @param  list<int>  $movementIds
     * @return Collection<int, string>
     */
    public function stockAfter(array $movementIds): Collection
    {
        return FuelMovement::query()->whereKey($movementIds)->get(['id', 'stock_after'])->pluck('stock_after', 'id');
    }
}
