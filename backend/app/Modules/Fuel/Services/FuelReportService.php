<?php

namespace App\Modules\Fuel\Services;

use App\Modules\Fuel\Enums\ConsumptionGroup;
use App\Modules\Fuel\Enums\EfficiencyStatus;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Repositories\FuelReportRepository;
use App\Modules\Fuel\Support\EfficiencyRange;
use App\Modules\Fuel\Support\FuelDecimal;
use App\Modules\Fuel\Support\ReportPeriod;
use stdClass;

/**
 * Reportes de combustible en un período de días del taller. Solo leen. El
 * dinero suma los totales guardados de cada despacho, sin recalcularlos ni
 * redondearlos otra vez.
 */
class FuelReportService
{
    public function __construct(private readonly FuelReportRepository $reports) {}

    /**
     * Galones y costo de los despachos vigentes, por vehículo o conductor.
     *
     * @return array{from: string, to: string, group_by: string, rows: list<array<string, mixed>>, totals: array{dispatches: int, gallons: string, total: string}}
     */
    public function consumption(ReportPeriod $period, ConsumptionGroup $group): array
    {
        $totals = ['dispatches' => 0, 'gallons' => FuelDecimal::gallons('0'), 'total' => FuelDecimal::money('0')];
        $rows = [];

        foreach ($this->reports->consumption($period, $group) as $row) {
            $rows[] = $line = [
                ...($group === ConsumptionGroup::Vehicle
                    ? ['vehicle' => $this->vehicle($row)]
                    : ['driver' => ['id' => (int) $row->id, 'name' => $row->name, 'license_number' => $row->license_number]]),
                'dispatches' => (int) $row->dispatches,
                'gallons' => FuelDecimal::gallons($row->gallons),
                'total' => FuelDecimal::money($row->total),
            ];

            $totals['dispatches'] += $line['dispatches'];
            $totals['gallons'] = FuelDecimal::addGallons($totals['gallons'], $line['gallons']);
            $totals['total'] = FuelDecimal::addMoney($totals['total'], $line['total']);
        }

        return ['from' => $period->from, 'to' => $period->to, 'group_by' => $group->value, 'rows' => $rows, 'totals' => $totals];
    }

    /**
     * Km por galón de cada vehículo en el período, frente al esperado. Con
     * onlyOutOfRange, solo los que se salen de su rango.
     *
     * @return array{from: string, to: string, tolerance: int, rows: list<array<string, mixed>>}
     */
    public function efficiency(ReportPeriod $period, bool $onlyOutOfRange = false): array
    {
        $rows = $this->reports->efficiency($period)->map(function (stdClass $row): array {
            $measured = $row->distance !== null;
            $gallons = $measured ? FuelDecimal::gallons($row->gallons) : null;
            $kmPerGallon = $measured ? FuelDecimal::kmPerGallon((int) $row->distance, $gallons) : null;
            $range = $row->expected_km_per_gallon === null
                ? null
                : EfficiencyRange::around(bcadd((string) $row->expected_km_per_gallon, '0', FuelDecimal::KM_PER_GALLON));

            $status = match ($range === null || $kmPerGallon === null ? null : $range->compare($kmPerGallon)) {
                null => EfficiencyStatus::Unknown,
                -1 => EfficiencyStatus::Below,
                0 => EfficiencyStatus::InRange,
                1 => EfficiencyStatus::Above,
            };

            return [
                'vehicle' => $this->vehicle($row),
                'dispatches' => (int) $row->dispatches,
                'distance' => $measured ? (int) $row->distance : null,
                'gallons' => $gallons,
                'km_per_gallon' => $kmPerGallon,
                'expected' => $range?->expected,
                'min' => $range?->min,
                'max' => $range?->max,
                'status' => $status->value,
                'status_label' => $status->label(),
            ];
        });

        if ($onlyOutOfRange) {
            $rows = $rows->filter(fn (array $row): bool => EfficiencyStatus::from($row['status'])->isOutOfRange())->values();
        }

        return [
            'from' => $period->from,
            'to' => $period->to,
            'tolerance' => (int) config('fuel.efficiency_tolerance'),
            'rows' => $rows->all(),
        ];
    }

    /**
     * Existencia inicial + entradas − despachos ± ajustes frente a la final.
     * Las existencias salen de lo que dejó el último movimiento, y no de
     * sumar: así una diferencia distinta de cero delata un historial alterado.
     * Los despachos van sin los anulados, que se anulan el mismo día.
     *
     * @return array{from: string, to: string, rows: list<array<string, mixed>>}
     */
    public function reconciliation(ReportPeriod $period): array
    {
        $tanks = $this->reports->tankMovements($period);
        $stocks = $this->reports->stockAfter(
            $tanks->flatMap(fn (stdClass $tank): array => [$tank->opening_id, $tank->closing_id])->filter()->unique()->values()->all(),
        );

        $rows = $tanks->map(function (stdClass $tank) use ($stocks): array {
            $opening = $tank->opening_id === null ? FuelDecimal::gallons('0') : $stocks[$tank->opening_id];
            $closing = $stocks[$tank->closing_id];
            $entries = FuelDecimal::gallons($tank->entry_gallons);
            $adjustments = FuelDecimal::gallons($tank->adjustment_gallons);
            // Los despachos restan y las anulaciones suman: el neto, en positivo.
            $dispatches = FuelDecimal::subtractGallons(
                '0',
                FuelDecimal::addGallons(FuelDecimal::gallons($tank->dispatch_gallons), FuelDecimal::gallons($tank->void_gallons)),
            );
            $calculated = FuelDecimal::addGallons(
                FuelDecimal::subtractGallons(FuelDecimal::addGallons($opening, $entries), $dispatches),
                $adjustments,
            );
            $type = FuelType::from($tank->fuel_type);

            return [
                'tank' => [
                    'id' => (int) $tank->id,
                    'name' => $tank->name,
                    'fuel_type' => $type->value,
                    'fuel_type_label' => $type->label(),
                ],
                'opening_stock' => $opening,
                'entries' => $entries,
                'dispatches' => $dispatches,
                'adjustments' => $adjustments,
                'closing_stock' => $closing,
                'difference' => FuelDecimal::subtractGallons($closing, $calculated),
            ];
        })->all();

        return ['from' => $period->from, 'to' => $period->to, 'rows' => $rows];
    }

    /**
     * @return array{id: int, plate: string, brand: ?string, model: ?string}
     */
    private function vehicle(stdClass $row): array
    {
        return ['id' => (int) $row->id, 'plate' => $row->plate, 'brand' => $row->brand, 'model' => $row->model];
    }
}
