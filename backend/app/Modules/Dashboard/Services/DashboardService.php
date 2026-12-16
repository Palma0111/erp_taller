<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Fuel\Enums\ConsumptionGroup;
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
 * Son ocho consultas fijas: no crecen con el número de órdenes ni de despachos.
 */
class DashboardService
{
    public function __construct(
        private readonly WorkOrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly FuelTankRepository $tanks,
        private readonly FuelReportService $fuelReports,
        private readonly FleetService $fleet,
    ) {}

    /**
     * «Este mes» va del día 1 a las 00:00 al día 1 del mes siguiente, en la
     * zona horaria del taller. El del combustible llega hasta hoy, y trae sus
     * fechas para que el Panel enlace a los reportes del mismo período.
     *
     * @return array{
     *     work_orders: array{received: int, in_progress: int, completed: int, overdue: int},
     *     delivered_this_month: array{month: string, count: int, total: string},
     *     low_stock_products: int,
     *     fuel: array{
     *         low_stock_tanks: int,
     *         this_month: array{from: string, to: string, dispatches: int, gallons: string, out_of_range_vehicles: int},
     *         fleet_sync: array{status: string, last_run_at: ?string},
     *     },
     *     timezone: string,
     * }
     */
    public function summary(): array
    {
        $timezone = (string) config('workshop.timezone');
        $now = CarbonImmutable::now($timezone);
        $monthStart = $now->startOfMonth();
        $byStatus = $this->orders->countByStatus();
        $delivered = $this->orders->deliveredBetween($monthStart, $monthStart->addMonthNoOverflow());

        $fuelPeriod = new ReportPeriod($monthStart->format('Y-m-d'), $now->format('Y-m-d'));
        $dispatched = $this->fuelReports->consumption($fuelPeriod, ConsumptionGroup::Vehicle)['totals'];

        return [
            'work_orders' => [
                'received' => $byStatus[WorkOrderStatus::Received->value] ?? 0,
                'in_progress' => $byStatus[WorkOrderStatus::InProgress->value] ?? 0,
                'completed' => $byStatus[WorkOrderStatus::Completed->value] ?? 0,
                'overdue' => $this->orders->countOverdue($now),
            ],
            'delivered_this_month' => [
                'month' => $now->format('Y-m'),
                'count' => $delivered['count'],
                'total' => $delivered['total'],
            ],
            'low_stock_products' => $this->products->countActiveLowStock(),
            'fuel' => [
                'low_stock_tanks' => $this->tanks->countActiveLowStock(),
                'this_month' => [
                    'from' => $fuelPeriod->from,
                    'to' => $fuelPeriod->to,
                    'dispatches' => $dispatched['dispatches'],
                    'gallons' => $dispatched['gallons'],
                    'out_of_range_vehicles' => count($this->fuelReports->efficiency($fuelPeriod, onlyOutOfRange: true)['rows']),
                ],
                'fleet_sync' => $this->fleet->syncHealth(),
            ],
            'timezone' => $timezone,
        ];
    }
}
