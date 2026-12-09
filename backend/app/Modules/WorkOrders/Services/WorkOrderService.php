<?php

namespace App\Modules\WorkOrders\Services;

use App\Modules\Vehicles\Exceptions\VehicleNotFoundException;
use App\Modules\Vehicles\Repositories\VehicleRepository;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Exceptions\InvalidWorkOrderTransitionException;
use App\Modules\WorkOrders\Exceptions\MileageBelowVehicleException;
use App\Modules\WorkOrders\Exceptions\VehicleHasOpenWorkOrderException;
use App\Modules\WorkOrders\Exceptions\WorkOrderClosedException;
use App\Modules\WorkOrders\Exceptions\WorkOrderItemNotFoundException;
use App\Modules\WorkOrders\Exceptions\WorkOrderItemsLockedException;
use App\Modules\WorkOrders\Exceptions\WorkOrderNotFoundException;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Modules\WorkOrders\Repositories\WorkOrderRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de las órdenes de trabajo. Las OT no se borran: se cancelan.
 *
 * Las operaciones que leen y luego escriben bloquean la fila que protegen
 * (el vehículo al crear, la orden al cambiarla) para que dos peticiones
 * simultáneas no se salten una regla.
 */
class WorkOrderService
{
    /** Campos que se editan con update(); el estado tiene su propia operación. */
    private const EDITABLE_FIELDS = ['reported_issue', 'diagnosis', 'notes', 'promised_at'];

    /** Campos de una línea. */
    private const ITEM_FIELDS = ['type', 'description', 'quantity', 'unit_price'];

    public function __construct(
        private readonly WorkOrderRepository $orders,
        private readonly VehicleRepository $vehicles,
    ) {}

    /**
     * @return LengthAwarePaginator<int, WorkOrder>
     */
    public function list(int $perPage, ?WorkOrderStatus $status = null, ?int $vehicleId = null): LengthAwarePaginator
    {
        return $this->orders->paginate($perPage, $status, $vehicleId);
    }

    /**
     * @throws WorkOrderNotFoundException
     */
    public function get(int $id): WorkOrder
    {
        return $this->orders->find($id) ?? throw new WorkOrderNotFoundException($id);
    }

    /**
     * Abre una orden recibida. El cliente sale del vehículo y el kilometraje
     * de entrada pasa a ser el del vehículo.
     *
     * @param  array{vehicle_id: int, mileage_in: int, reported_issue: string, promised_at?: mixed}  $data
     *
     * @throws VehicleNotFoundException
     * @throws VehicleHasOpenWorkOrderException
     * @throws MileageBelowVehicleException
     */
    public function create(array $data, int $creatorId): WorkOrder
    {
        $order = DB::transaction(function () use ($data, $creatorId): WorkOrder {
            $vehicleId = (int) $data['vehicle_id'];
            $vehicle = $this->vehicles->findForUpdate($vehicleId)
                ?? throw new VehicleNotFoundException($vehicleId);

            $open = $this->orders->findOpenForVehicle($vehicle->id);
            if ($open !== null) {
                throw new VehicleHasOpenWorkOrderException($vehicle->id, $open->folio());
            }

            $mileage = (int) $data['mileage_in'];
            if ($mileage < $vehicle->mileage) {
                throw new MileageBelowVehicleException($vehicle->mileage);
            }

            $this->vehicles->updateMileage($vehicle, $mileage);

            return $this->orders->create([
                'vehicle_id' => $vehicle->id,
                'client_id' => $vehicle->client_id,
                'created_by' => $creatorId,
                'status' => WorkOrderStatus::Received,
                'mileage_in' => $mileage,
                'reported_issue' => $data['reported_issue'],
                'promised_at' => $data['promised_at'] ?? null,
            ]);
        });

        return $this->orders->loadDetail($order);
    }

    /**
     * Cambia la falla, el diagnóstico, las notas o la fecha prometida. Otros
     * campos se ignoran.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderClosedException
     */
    public function update(int $id, array $data): WorkOrder
    {
        $order = DB::transaction(function () use ($id, $data): WorkOrder {
            $order = $this->lockOrder($id);

            if ($order->status->isFinal()) {
                throw new WorkOrderClosedException($order->id, $order->status);
            }

            $this->orders->update($order, array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)));

            return $order;
        });

        return $this->orders->loadDetail($order);
    }

    /**
     * Pasa la orden a otro estado y guarda la fecha del cambio.
     *
     * @throws WorkOrderNotFoundException
     * @throws InvalidWorkOrderTransitionException
     */
    public function changeStatus(int $id, WorkOrderStatus $target): WorkOrder
    {
        $order = DB::transaction(function () use ($id, $target): WorkOrder {
            $order = $this->lockOrder($id);

            if (! $order->status->canTransitionTo($target)) {
                throw new InvalidWorkOrderTransitionException($order->status, $target);
            }

            $attributes = ['status' => $target];
            $column = $target->timestampColumn();
            if ($column !== null) {
                $attributes[$column] = now();
            }

            $this->orders->update($order, $attributes);

            return $order;
        });

        return $this->orders->loadDetail($order);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemsLockedException
     */
    public function addItem(int $orderId, array $data): WorkOrderItem
    {
        return DB::transaction(function () use ($orderId, $data): WorkOrderItem {
            $order = $this->lockOrderForItemChanges($orderId);

            return $this->orders->createItem($order, $this->itemAttributes($data));
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemNotFoundException
     * @throws WorkOrderItemsLockedException
     */
    public function updateItem(int $orderId, int $itemId, array $data): WorkOrderItem
    {
        return DB::transaction(function () use ($orderId, $itemId, $data): WorkOrderItem {
            $order = $this->lockOrderForItemChanges($orderId);

            return $this->orders->updateItem($this->item($order, $itemId), $this->itemAttributes($data));
        });
    }

    /**
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemNotFoundException
     * @throws WorkOrderItemsLockedException
     */
    public function removeItem(int $orderId, int $itemId): void
    {
        DB::transaction(function () use ($orderId, $itemId): void {
            $order = $this->lockOrderForItemChanges($orderId);

            $this->orders->deleteItem($this->item($order, $itemId));
        });
    }

    /**
     * @throws WorkOrderNotFoundException
     */
    private function lockOrder(int $id): WorkOrder
    {
        return $this->orders->findForUpdate($id) ?? throw new WorkOrderNotFoundException($id);
    }

    /**
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemsLockedException
     */
    private function lockOrderForItemChanges(int $id): WorkOrder
    {
        $order = $this->lockOrder($id);

        if (! $order->status->allowsItemChanges()) {
            throw new WorkOrderItemsLockedException($order->id, $order->status);
        }

        return $order;
    }

    /**
     * Una línea de otra orden se trata como inexistente.
     *
     * @throws WorkOrderItemNotFoundException
     */
    private function item(WorkOrder $order, int $itemId): WorkOrderItem
    {
        return $this->orders->findItem($order, $itemId) ?? throw new WorkOrderItemNotFoundException($itemId);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function itemAttributes(array $data): array
    {
        return array_intersect_key($data, array_flip(self::ITEM_FIELDS));
    }
}
