<?php

namespace App\Modules\Dashboard\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Permission;
use App\Modules\Fuel\Enums\ConsumptionGroup;
use App\Modules\Fuel\Models\FuelDispatch;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Repositories\FuelDispatchRepository;
use App\Modules\Fuel\Repositories\FuelTankRepository;
use App\Modules\Fuel\Services\FleetService;
use App\Modules\Fuel\Services\FuelReportService;
use App\Modules\Fuel\Support\ReportPeriod;
use App\Modules\Inventory\Repositories\ProductRepository;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Repositories\WorkOrderRepository;
use Carbon\CarbonImmutable;

/**
 * Indicadores del Panel, con los datos que ya guardan los demás módulos.
 * Cada regla vive en su módulo, para que el Panel y las
 * listas filtradas a las que lleva cuenten lo mismo.
 *
 * Son trece consultas fijas como máximo: no crecen con el número de órdenes ni de despachos.
 */
class DashboardService
{
    /** Cuántos despachos recientes muestra el Panel. */
    public const RECENT_DISPATCHES = 5;

    public function __construct(
        private readonly WorkOrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly FuelTankRepository $tanks,
        private readonly FuelDispatchRepository $dispatches,
        private readonly FuelReportService $fuelReports,
        private readonly FleetService $fleet,
    ) {}

    /**
     * Cada sección sale solo si el usuario puede ver su módulo; si no, es null
     * y no se consulta.
     *
     * @return array{
     *     work_orders: ?array{received: int, in_progress: int, completed: int, overdue: int},
     *     delivered_this_month: ?array{month: string, count: int, total: ?string},
     *     low_stock_products: ?int,
     *     fuel: ?array{
     *         low_stock_tanks: int,
     *         tanks: list<array<string, mixed>>,
     *         today: array{date: string, dispatches: int, gallons: string, mine: ?array{dispatches: int, gallons: string}},
     *         this_month: array{from: string, to: string, dispatches: int, gallons: string, out_of_range_vehicles: int, unusual_readings: int},
     *         recent_dispatches: list<array<string, mixed>>,
     *         fleet_sync: array{status: string, last_run_at: ?string},
     *     },
     *     timezone: string,
     * }
     */
    public function summary(User $user): array
    {
        $timezone = (string) config('workshop.timezone');
        $now = CarbonImmutable::now($timezone);
        $seesOrders = $user->hasPermission(Permission::WorkOrdersView);

        return [
            'work_orders' => $seesOrders ? $this->workOrders($now) : null,
            'delivered_this_month' => $seesOrders
                ? $this->deliveredThisMonth($now, withTotal: $user->hasPermission(Permission::WorkOrdersClose))
                : null,
            'low_stock_products' => $user->hasPermission(Permission::ProductsView)
                ? $this->products->countActiveLowStock()
                : null,
            'fuel' => $user->hasPermission(Permission::FuelView) ? $this->fuel($now, $user) : null,
            'timezone' => $timezone,
        ];
    }

    /**
     * @return array{received: int, in_progress: int, completed: int, overdue: int}
     */
    private function workOrders(CarbonImmutable $now): array
    {
        $byStatus = $this->orders->countByStatus();

        return [
            'received' => $byStatus[WorkOrderStatus::Received->value] ?? 0,
            'in_progress' => $byStatus[WorkOrderStatus::InProgress->value] ?? 0,
            'completed' => $byStatus[WorkOrderStatus::Completed->value] ?? 0,
            'overdue' => $this->orders->countOverdue($now),
        ];
    }

    /**
     * Del día 1 a las 00:00 al día 1 del mes siguiente, en la zona horaria del
     * taller. El total en dinero es solo para quien entrega órdenes.
     *
     * @return array{month: string, count: int, total: ?string}
     */
    private function deliveredThisMonth(CarbonImmutable $now, bool $withTotal): array
    {
        $monthStart = $now->startOfMonth();
        $delivered = $this->orders->deliveredBetween($monthStart, $monthStart->addMonthNoOverflow());

        return [
            'month' => $now->format('Y-m'),
            'count' => $delivered['count'],
            'total' => $withTotal ? $delivered['total'] : null,
        ];
    }

    /**
     * El mes del combustible llega hasta hoy, y trae sus fechas para que el
     * Panel enlace a los reportes del mismo período. «Mis despachos» de hoy
     * salen solo para quien puede despachar.
     *
     * @return array{
     *     low_stock_tanks: int,
     *     tanks: list<array<string, mixed>>,
     *     today: array{date: string, dispatches: int, gallons: string, mine: ?array{dispatches: int, gallons: string}},
     *     this_month: array{from: string, to: string, dispatches: int, gallons: string, out_of_range_vehicles: int, unusual_readings: int},
     *     recent_dispatches: list<array<string, mixed>>,
     *     fleet_sync: array{status: string, last_run_at: ?string},
     * }
     */
    private function fuel(CarbonImmutable $now, User $user): array
    {
        $period = new ReportPeriod($now->startOfMonth()->format('Y-m-d'), $now->format('Y-m-d'));
        $dispatched = $this->fuelReports->consumption($period, ConsumptionGroup::Vehicle)['totals'];
        $tanks = $this->tanks->allActive();
        $today = $now->startOfDay();
        $todayTotals = $this->dispatches->totalsBetween($today, $today->addDay(), $user->id);

        return [
            'low_stock_tanks' => $tanks->filter(fn (FuelTank $tank): bool => $tank->isLowStock())->count(),
            'tanks' => $tanks->map(fn (FuelTank $tank): array => [
                'id' => $tank->id,
                'name' => $tank->name,
                'fuel_type' => $tank->fuel_type->value,
                'capacity' => $tank->capacity,
                'stock' => $tank->stock,
                'min_stock' => $tank->min_stock,
                'low_stock' => $tank->isLowStock(),
            ])->values()->all(),
            'today' => [
                'date' => $today->format('Y-m-d'),
                'dispatches' => $todayTotals['dispatches'],
                'gallons' => $todayTotals['gallons'],
                'mine' => $user->hasPermission(Permission::FuelDispatch) ? $todayTotals['mine'] : null,
            ],
            'this_month' => [
                'from' => $period->from,
                'to' => $period->to,
                'dispatches' => $dispatched['dispatches'],
                'gallons' => $dispatched['gallons'],
                'out_of_range_vehicles' => count($this->fuelReports->efficiency($period, onlyOutOfRange: true)['rows']),
                'unusual_readings' => $this->dispatches->countUnusualReadings($period->start, $period->end),
            ],
            'recent_dispatches' => $this->dispatches->latest(self::RECENT_DISPATCHES)->map(fn (FuelDispatch $dispatch): array => [
                'id' => $dispatch->id,
                'dispatched_at' => $dispatch->dispatched_at->toIso8601String(),
                'tank' => ['id' => $dispatch->tank->id, 'name' => $dispatch->tank->name],
                'fleet_vehicle' => ['id' => $dispatch->fleetVehicle->id, 'plate' => $dispatch->fleetVehicle->plate],
                'driver' => ['id' => $dispatch->driver->id, 'name' => $dispatch->driver->name],
                'gallons' => $dispatch->gallons,
                'is_voided' => $dispatch->isVoided(),
                'reading_issues' => $dispatch->readingIssues(),
            ])->values()->all(),
            'fleet_sync' => $this->fleet->syncHealth(),
        ];
    }
}
