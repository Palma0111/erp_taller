<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Permission;
use App\Modules\Fuel\Enums\ConsumptionGroup;
use App\Modules\Fuel\Http\Requests\FuelConsumptionRequest;
use App\Modules\Fuel\Http\Requests\FuelEfficiencyRequest;
use App\Modules\Fuel\Http\Requests\FuelReportRequest;
use App\Modules\Fuel\Services\FuelReportService;
use App\Shared\Support\Csv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Reportes de combustible, en JSON o en CSV (format=csv). El CSV
 * lleva los mismos datos, con todos sus decimales. El costo es solo para quien
 * tiene fuel.costs: sin él va en null, y el CSV sale sin esa columna.
 */
class FuelReportController extends Controller
{
    public function __construct(private readonly FuelReportService $reports) {}

    public function consumption(FuelConsumptionRequest $request): JsonResponse|Response
    {
        $group = $request->group();
        $report = $this->reports->consumption($request->period(), $group);
        $seesCosts = $request->user()->can(Permission::FuelCosts->value);

        if (! $seesCosts) {
            $report['rows'] = array_map(fn (array $row): array => [...$row, 'total' => null], $report['rows']);
            $report['totals']['total'] = null;
        }

        if (! $request->wantsCsv()) {
            return response()->json(['data' => $report]);
        }

        $byVehicle = $group === ConsumptionGroup::Vehicle;

        return Csv::download(
            $this->filename($byVehicle ? 'consumo-por-vehiculo' : 'consumo-por-conductor', $report),
            [...($byVehicle ? ['Placa', 'Marca', 'Modelo'] : ['Conductor', 'Licencia']), 'Despachos', 'Galones', ...($seesCosts ? ['Costo'] : [])],
            array_map(fn (array $row): array => [
                ...($byVehicle
                    ? [$row['vehicle']['plate'], $row['vehicle']['brand'], $row['vehicle']['model']]
                    : [$row['driver']['name'], $row['driver']['license_number']]),
                $row['dispatches'],
                $row['gallons'],
                ...($seesCosts ? [$row['total']] : []),
            ], $report['rows']),
        );
    }

    public function efficiency(FuelEfficiencyRequest $request): JsonResponse|Response
    {
        $report = $this->reports->efficiency($request->period(), $request->onlyOutOfRange());

        if (! $request->wantsCsv()) {
            return response()->json(['data' => $report]);
        }

        return Csv::download(
            $this->filename('rendimiento', $report),
            ['Placa', 'Marca', 'Modelo', 'Despachos', 'Kilómetros', 'Galones medidos', 'Km por galón', 'Esperado', 'Mínimo', 'Máximo', 'Resultado'],
            array_map(fn (array $row): array => [
                $row['vehicle']['plate'],
                $row['vehicle']['brand'],
                $row['vehicle']['model'],
                $row['dispatches'],
                $row['distance'],
                $row['gallons'],
                $row['km_per_gallon'],
                $row['expected'],
                $row['min'],
                $row['max'],
                $row['status_label'],
            ], $report['rows']),
        );
    }

    public function reconciliation(FuelReportRequest $request): JsonResponse|Response
    {
        $report = $this->reports->reconciliation($request->period());

        if (! $request->wantsCsv()) {
            return response()->json(['data' => $report]);
        }

        return Csv::download(
            $this->filename('conciliacion', $report),
            ['Tanque', 'Combustible', 'Existencia inicial', 'Entradas', 'Despachos', 'Ajustes', 'Existencia final', 'Diferencia'],
            array_map(fn (array $row): array => [
                $row['tank']['name'],
                $row['tank']['fuel_type_label'],
                $row['opening_stock'],
                $row['entries'],
                $row['dispatches'],
                $row['adjustments'],
                $row['closing_stock'],
                $row['difference'],
            ], $report['rows']),
        );
    }

    /**
     * @param  array{from: string, to: string}  $report
     */
    private function filename(string $name, array $report): string
    {
        return "combustible-{$name}_{$report['from']}_{$report['to']}.csv";
    }
}
