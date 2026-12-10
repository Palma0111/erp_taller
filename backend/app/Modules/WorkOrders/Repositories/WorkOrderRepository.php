<?php

namespace App\Modules\WorkOrders\Repositories;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Acceso a datos de órdenes de trabajo y sus líneas. No contiene reglas de negocio.
 */
class WorkOrderRepository
{
    /** Relaciones que acompañan al detalle de una orden. */
    private const DETAIL_RELATIONS = ['vehicle', 'client', 'creator', 'items.product'];

    /**
     * De la más reciente a la más antigua. Las líneas se cargan (una consulta
     * por página) para calcular el total con la misma regla que el detalle.
     *
     * @return LengthAwarePaginator<int, WorkOrder>
     */
    public function paginate(int $perPage, ?WorkOrderStatus $status = null, ?int $vehicleId = null): LengthAwarePaginator
    {
        return WorkOrder::query()
            ->with(['vehicle', 'client', 'items'])
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($vehicleId !== null, fn ($query) => $query->where('vehicle_id', $vehicleId))
            ->orderByDesc('id')
            ->paginate($perPage);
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
            ->where('vehicle_id', $vehicleId)
            ->whereIn('status', WorkOrderStatus::openValues())
            ->first();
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
     * Líneas de la orden que vienen del catálogo, en el orden en que se agregaron.
     *
     * @return Collection<int, WorkOrderItem>
     */
    public function itemsWithProduct(WorkOrder $order): Collection
    {
        return $order->items()->whereNotNull('product_id')->get();
    }
}
