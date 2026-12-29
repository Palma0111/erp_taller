<?php

namespace App\Modules\WorkOrders\Repositories;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Shared\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Acceso a datos de órdenes de trabajo y sus líneas. No contiene reglas de negocio.
 */
class WorkOrderRepository
{
    /** Relaciones que acompañan al detalle de una orden. */
    private const DETAIL_RELATIONS = ['vehicle', 'driver', 'creator', 'items.product'];

    /**
     * De la más reciente a la más antigua. Las líneas se cargan (una consulta
     * por página) para calcular el total con la misma regla que el detalle.
     * Con overdueAt, solo las atrasadas en ese momento (ver whereOverdue).
     *
     * @return LengthAwarePaginator<int, WorkOrder>
     */
    public function paginate(
        int $perPage,
        ?WorkOrderStatus $status = null,
        ?int $vehicleId = null,
        ?CarbonInterface $overdueAt = null,
    ): LengthAwarePaginator {
        return WorkOrder::query()
            ->with(['vehicle', 'driver', 'items'])
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($vehicleId !== null, fn ($query) => $query->where('fleet_vehicle_id', $vehicleId))
            ->when($overdueAt !== null, fn (Builder $query) => $this->whereOverdue($query, $overdueAt))
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Cantidad de órdenes por estado, en una sola consulta. Un estado sin
     * órdenes no aparece.
     *
     * @return array<string, int> valor del estado => cantidad
     */
    public function countByStatus(): array
    {
        return WorkOrder::query()
            ->toBase()
            ->select('status')
            ->selectRaw('COUNT(*) AS orders')
            ->groupBy('status')
            ->pluck('orders', 'status')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    public function countOverdue(CarbonInterface $at): int
    {
        return $this->whereOverdue(WorkOrder::query(), $at)->count();
    }

    /**
     * Órdenes entregadas en [from, until) y la suma de sus totales, en una
     * sola consulta. Cada línea se redondea a 2 decimales antes de sumar,
     * como en WorkOrder::total(); ROUND de MariaDB con DECIMAL redondea la
     * mitad hacia arriba, igual que bcround.
     *
     * @return array{count: int, total: string}
     */
    public function deliveredBetween(CarbonInterface $from, CarbonInterface $until): array
    {
        $row = DB::table('work_orders')
            ->leftJoin('work_order_items', 'work_order_items.work_order_id', '=', 'work_orders.id')
            ->where('work_orders.status', WorkOrderStatus::Delivered->value)
            ->where('work_orders.delivered_at', '>=', $this->inAppTimezone($from))
            ->where('work_orders.delivered_at', '<', $this->inAppTimezone($until))
            ->selectRaw('COUNT(DISTINCT work_orders.id) AS orders')
            ->selectRaw('COALESCE(SUM(ROUND(work_order_items.quantity * work_order_items.unit_price, 2)), 0) AS total')
            ->first();

        return [
            'count' => (int) $row->orders,
            'total' => Decimal::normalize((string) $row->total),
        ];
    }

    public function find(int $id): ?WorkOrder
    {
        return WorkOrder::query()->with(self::DETAIL_RELATIONS)->find($id);
    }

    /**
     * Lee la orden y bloquea su fila hasta que termine la transacción, para que
     * un cambio de estado y un cambio de líneas no se crucen.
     */
    public function findForUpdate(int $id): ?WorkOrder
    {
        return WorkOrder::query()->lockForUpdate()->find($id);
    }

    /** La orden recibida o en proceso del vehículo, si tiene una. */
    public function findOpenForVehicle(int $vehicleId): ?WorkOrder
    {
        return WorkOrder::query()
            ->where('fleet_vehicle_id', $vehicleId)
            ->whereIn('status', WorkOrderStatus::openValues())
            ->first();
    }

    /**
     * El kilometraje de entrada más alto entre las órdenes del vehículo, sin
     * contar las canceladas; null si no tiene.
     */
    public function highestMileageForVehicle(int $vehicleId): ?int
    {
        $mileage = WorkOrder::query()
            ->where('fleet_vehicle_id', $vehicleId)
            ->where('status', '!=', WorkOrderStatus::Cancelled)
            ->max('mileage_in');

        return $mileage === null ? null : (int) $mileage;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): WorkOrder
    {
        return WorkOrder::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(WorkOrder $order, array $attributes): void
    {
        $order->update($attributes);
    }

    /** Recarga la orden con todo lo que muestra su detalle. */
    public function loadDetail(WorkOrder $order): WorkOrder
    {
        return $order->load(self::DETAIL_RELATIONS);
    }

    public function findItem(WorkOrder $order, int $itemId): ?WorkOrderItem
    {
        return $order->items()->whereKey($itemId)->first();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createItem(WorkOrder $order, array $attributes): WorkOrderItem
    {
        return $order->items()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateItem(WorkOrderItem $item, array $attributes): WorkOrderItem
    {
        $item->update($attributes);

        return $item;
    }

    public function deleteItem(WorkOrderItem $item): void
    {
        $item->delete();
    }

    /**
     * Atrasada: tiene fecha prometida anterior a «at» y todavía no se entrega
     * ni se cancela. Una orden sin fecha prometida nunca está atrasada.
     *
     * @param  Builder<WorkOrder>  $query
     * @return Builder<WorkOrder>
     */
    private function whereOverdue(Builder $query, CarbonInterface $at): Builder
    {
        return $query
            ->whereIn('status', WorkOrderStatus::notFinalValues())
            ->where('promised_at', '<', $this->inAppTimezone($at));
    }

    /**
     * Laravel escribe la fecha en la consulta con la hora de su zona, sin
     * convertirla: se pasa a la zona en que se guardan las fechas (UTC).
     */
    private function inAppTimezone(CarbonInterface $moment): CarbonInterface
    {
        return $moment->toImmutable()->setTimezone(config('app.timezone'));
    }

    /**
     * Líneas de la orden que vienen del catálogo, en el orden en que se agregaron.
     *
     * @return Collection<int, WorkOrderItem>
     */
    public function itemsWithProduct(WorkOrder $order): Collection
    {
        return $order->items()->whereNotNull('product_id')->get();
    }
}
