<?php

namespace App\Modules\Dashboard\Services;

use App\Modules\Inventory\Repositories\ProductRepository;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Repositories\WorkOrderRepository;
use Carbon\CarbonImmutable;

/**
 * Indicadores del Panel, con los datos que ya guardan los demás módulos.
 * Cada regla vive en el repositorio de su módulo, para que el Panel y las
 * listas filtradas a las que lleva cuenten lo mismo.
 *
 * Son cuatro consultas fijas: no crecen con el número de órdenes.
 */
class DashboardService
{
    public function __construct(
        private readonly WorkOrderRepository $orders,
        private readonly ProductRepository $products,
    ) {}

    /**
     * «Este mes» va del día 1 a las 00:00 al día 1 del mes siguiente, en la
     * zona horaria del taller.
     *
     * @return array{
     *     work_orders: array{received: int, in_progress: int, completed: int, overdue: int},
     *     delivered_this_month: array{month: string, count: int, total: string},
     *     low_stock_products: int,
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
            'timezone' => $timezone,
        ];
    }
}
