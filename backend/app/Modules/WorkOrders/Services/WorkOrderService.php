<?php

namespace App\Modules\WorkOrders\Services;

use App\Modules\Fuel\Exceptions\FleetVehicleInactiveException;
use App\Modules\Fuel\Exceptions\FleetVehicleNotFoundException;
use App\Modules\Fuel\Repositories\FleetRepository;
use App\Modules\Inventory\Exceptions\InsufficientStockException;
use App\Modules\Inventory\Exceptions\ProductInactiveException;
use App\Modules\Inventory\Exceptions\ProductNotFoundException;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\WorkOrders\Enums\WorkOrderItemType;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Exceptions\InvalidWorkOrderTransitionException;
use App\Modules\WorkOrders\Exceptions\ItemProductLockedException;
use App\Modules\WorkOrders\Exceptions\LaborItemWithProductException;
use App\Modules\WorkOrders\Exceptions\MileageBelowVehicleException;
use App\Modules\WorkOrders\Exceptions\VehicleHasOpenWorkOrderException;
use App\Modules\WorkOrders\Exceptions\WorkOrderClosedException;
use App\Modules\WorkOrders\Exceptions\WorkOrderFieldsForbiddenException;
use App\Modules\WorkOrders\Exceptions\WorkOrderItemNotFoundException;
use App\Modules\WorkOrders\Exceptions\WorkOrderItemsLockedException;
use App\Modules\WorkOrders\Exceptions\WorkOrderNotFoundException;
use App\Modules\WorkOrders\Models\WorkOrder;
use App\Modules\WorkOrders\Models\WorkOrderItem;
use App\Modules\WorkOrders\Repositories\WorkOrderRepository;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reglas de negocio de las órdenes de trabajo. Las OT no se borran: se cancelan.
 *
 * Las operaciones que leen y luego escriben bloquean la fila que protegen
 * (el vehículo de la flota al crear, la orden al cambiarla) para que dos peticiones
 * simultáneas no se salten una regla.
 *
 * Los repuestos del catálogo mueven el inventario: salen al agregar la línea
 * y vuelven al quitarla o al cancelar la orden. La orden se bloquea primero y
 * el producto después, siempre en la misma transacción.
 */
class WorkOrderService
{
    /** Campos que se editan con update(); el estado tiene su propia operación. */
    private const EDITABLE_FIELDS = ['reported_issue', 'diagnosis', 'notes', 'promised_at'];

    /** Lo único que cambia quien solo diagnostica (el mecánico). */
    private const DIAGNOSIS_FIELDS = ['diagnosis', 'notes'];

    /** Campos de una línea. */
    private const ITEM_FIELDS = ['type', 'product_id', 'description', 'quantity', 'unit_price'];

    public function __construct(
        private readonly WorkOrderRepository $orders,
        private readonly FleetRepository $fleet,
        private readonly StockService $stock,
    ) {}

    /**
     * Con overdue, solo las atrasadas en este momento: la misma regla que
     * cuenta el Panel.
     *
     * @return LengthAwarePaginator<int, WorkOrder>
     */
    public function list(int $perPage, ?WorkOrderStatus $status = null, ?int $vehicleId = null, bool $overdue = false): LengthAwarePaginator
    {
        return $this->orders->paginate($perPage, $status, $vehicleId, $overdue ? Carbon::now() : null);
    }

    /**
     * @throws WorkOrderNotFoundException
     */
    public function get(int $id): WorkOrder
    {
        return $this->orders->find($id) ?? throw new WorkOrderNotFoundException($id);
    }

    /**
     * Abre una orden recibida sobre un vehículo activo de la flota. Guarda al
     * conductor que tiene asignado en ese momento. El kilometraje de entrada
     * no baja del último conocido: el de la API o el de una orden anterior.
     * La orden no cambia el odómetro, que es dato de la API.
     *
     * @param  array{fleet_vehicle_id: int, mileage_in: int, reported_issue: string, promised_at?: mixed}  $data
     *
     * @throws FleetVehicleNotFoundException
     * @throws FleetVehicleInactiveException
     * @throws VehicleHasOpenWorkOrderException
     * @throws MileageBelowVehicleException
     */
    public function create(array $data, int $creatorId): WorkOrder
    {
        $order = DB::transaction(function () use ($data, $creatorId): WorkOrder {
            $vehicleId = (int) $data['fleet_vehicle_id'];
            $vehicle = $this->fleet->findVehicleForUpdate($vehicleId)
                ?? throw new FleetVehicleNotFoundException($vehicleId);

            if (! $vehicle->is_active) {
                throw new FleetVehicleInactiveException($vehicle->plate);
            }

            $open = $this->orders->findOpenForVehicle($vehicle->id);
            if ($open !== null) {
                throw new VehicleHasOpenWorkOrderException($vehicle->id, $open->folio());
            }

            $mileage = (int) $data['mileage_in'];
            $lastMileage = $this->lastKnownMileage($vehicle->id, $vehicle->odometer);
            if ($lastMileage !== null && $mileage < $lastMileage) {
                throw new MileageBelowVehicleException($lastMileage);
            }

            return $this->orders->create([
                'fleet_vehicle_id' => $vehicle->id,
                'driver_id' => $vehicle->driver_id,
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
     * Como update(), para quien solo puede cambiar el diagnóstico y las notas.
     * Recibe la orden completa (PUT): la falla y la fecha prometida deben
     * venir sin cambios. La fecha se compara al minuto, la precisión con la
     * que se captura.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderClosedException
     * @throws WorkOrderFieldsForbiddenException
     */
    public function updateDiagnosis(int $id, array $data): WorkOrder
    {
        $order = DB::transaction(function () use ($id, $data): WorkOrder {
            $order = $this->lockOrder($id);

            if ($order->status->isFinal()) {
                throw new WorkOrderClosedException($order->id, $order->status);
            }

            $changed = [];
            if (array_key_exists('reported_issue', $data) && $data['reported_issue'] !== $order->reported_issue) {
                $changed[] = 'reported_issue';
            }
            if (array_key_exists('promised_at', $data) && ! $this->sameMinute($order->promised_at, $data['promised_at'])) {
                $changed[] = 'promised_at';
            }
            if ($changed !== []) {
                throw new WorkOrderFieldsForbiddenException($changed);
            }

            $this->orders->update($order, array_intersect_key($data, array_flip(self::DIAGNOSIS_FIELDS)));

            return $order;
        });

        return $this->orders->loadDetail($order);
    }

    /**
     * Pasa la orden a otro estado y guarda la fecha del cambio. Al cancelarla,
     * sus repuestos del catálogo vuelven al inventario; las líneas se quedan
     * en la orden como historial.
     *
     * @throws WorkOrderNotFoundException
     * @throws InvalidWorkOrderTransitionException
     */
    public function changeStatus(int $id, WorkOrderStatus $target, int $userId): WorkOrder
    {
        $order = DB::transaction(function () use ($id, $target, $userId): WorkOrder {
            $order = $this->lockOrder($id);

            if (! $order->status->canTransitionTo($target)) {
                throw new InvalidWorkOrderTransitionException($order->status, $target);
            }

            $attributes = ['status' => $target];
            $column = $target->timestampColumn();
            if ($column !== null) {
                $attributes[$column] = now();
            }

            if ($target === WorkOrderStatus::Cancelled) {
                $this->returnStock($order, $userId);
            }

            $this->orders->update($order, $attributes);

            return $order;
        });

        return $this->orders->loadDetail($order);
    }

    /**
     * Agrega una línea. Si es un repuesto del catálogo, lo saca del inventario;
     * si no alcanza la existencia, la línea no se agrega.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemsLockedException
     * @throws LaborItemWithProductException
     * @throws ProductNotFoundException
     * @throws ProductInactiveException
     * @throws InsufficientStockException
     */
    public function addItem(int $orderId, array $data, int $userId): WorkOrderItem
    {
        return DB::transaction(function () use ($orderId, $data, $userId): WorkOrderItem {
            $order = $this->lockOrderForItemChanges($orderId);
            $attributes = $this->itemAttributes($data);
            $productId = $attributes['product_id'] ?? null;

            if ($productId !== null) {
                if ($this->typeOf($attributes['type'] ?? null) !== WorkOrderItemType::Part) {
                    throw new LaborItemWithProductException;
                }

                $attributes = $this->withProductDefaults($attributes, $this->stock->lockForNewItem((int) $productId));
            }

            $item = $this->orders->createItem($order, $attributes);

            if ($productId !== null) {
                $this->stock->takeForItem($item, $userId);
            }

            return $item;
        });
    }

    /**
     * Cambia una línea. Si es del catálogo, saca o devuelve la diferencia de
     * cantidad; su producto y su tipo no cambian.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemNotFoundException
     * @throws WorkOrderItemsLockedException
     * @throws ItemProductLockedException
     * @throws InsufficientStockException
     */
    public function updateItem(int $orderId, int $itemId, array $data, int $userId): WorkOrderItem
    {
        return DB::transaction(function () use ($orderId, $itemId, $data, $userId): WorkOrderItem {
            $order = $this->lockOrderForItemChanges($orderId);
            $item = $this->item($order, $itemId);
            $attributes = $this->itemAttributes($data);

            $this->assertProductUnchanged($item, $attributes);
            unset($attributes['product_id']);

            if ($item->product_id !== null) {
                $attributes = $this->withProductDefaults($attributes, $item->product);
            }

            $previousQuantity = $item->quantity;
            $item = $this->orders->updateItem($item, $attributes);

            if ($item->product_id !== null) {
                $this->stock->changeItemQuantity($item, $previousQuantity, $userId);
            }

            return $item;
        });
    }

    /**
     * Quita una línea. Si es del catálogo, su repuesto vuelve al inventario.
     *
     * @throws WorkOrderNotFoundException
     * @throws WorkOrderItemNotFoundException
     * @throws WorkOrderItemsLockedException
     */
    public function removeItem(int $orderId, int $itemId, int $userId): void
    {
        DB::transaction(function () use ($orderId, $itemId, $userId): void {
            $order = $this->lockOrderForItemChanges($orderId);
            $item = $this->item($order, $itemId);

            if ($item->product_id !== null) {
                $this->stock->returnItem($item, $userId);
            }

            $this->orders->deleteItem($item);
        });
    }

    /** Devuelve al inventario los repuestos del catálogo de la orden. */
    private function returnStock(WorkOrder $order, int $userId): void
    {
        $items = $this->orders->itemsWithProduct($order);
        if ($items->isEmpty()) {
            return;
        }

        $this->stock->lockProducts($items->pluck('product_id')->all());

        foreach ($items as $item) {
            $this->stock->returnItem($item, $userId);
        }
    }

    /**
     * Una línea del catálogo no cambia de producto ni pasa a mano de obra, y
     * una línea sin producto no pasa a tenerlo.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ItemProductLockedException
     */
    private function assertProductUnchanged(WorkOrderItem $item, array $attributes): void
    {
        if (array_key_exists('product_id', $attributes)) {
            // Desde la API puede llegar como texto.
            $requested = $attributes['product_id'] === null ? null : (int) $attributes['product_id'];

            if ($requested !== $item->product_id) {
                throw new ItemProductLockedException($item->id);
            }
        }

        $type = $this->typeOf($attributes['type'] ?? $item->type);
        if ($item->product_id !== null && $type !== WorkOrderItemType::Part) {
            throw new ItemProductLockedException($item->id);
        }
    }

    /**
     * Una línea del catálogo sin descripción o sin precio toma los del producto.
     * Si se envían, se respetan: por ejemplo, un descuento.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withProductDefaults(array $attributes, Product $product): array
    {
        $attributes['description'] ??= $product->name;
        $attributes['unit_price'] ??= $product->price;

        return $attributes;
    }

    private function typeOf(WorkOrderItemType|string|null $type): ?WorkOrderItemType
    {
        return is_string($type) ? WorkOrderItemType::tryFrom($type) : $type;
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

    private function sameMinute(?CarbonInterface $current, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return $current === null;
        }

        return $current !== null
            && $current->copy()->startOfMinute()->equalTo(Carbon::parse((string) $value)->startOfMinute());
    }

    /**
     * Lo que necesita la ficha del vehículo para abrirle una orden: si está
     * activo, el último kilometraje conocido y la orden abierta, si tiene.
     *
     * @return array{is_active: bool, last_mileage: ?int, open_work_order: ?array{id: int, folio: string, status: string}}
     *
     * @throws FleetVehicleNotFoundException
     */
    public function workshopStatus(int $vehicleId): array
    {
        $vehicle = $this->fleet->findVehicle($vehicleId) ?? throw new FleetVehicleNotFoundException($vehicleId);
        $open = $this->orders->findOpenForVehicle($vehicle->id);

        return [
            'is_active' => $vehicle->is_active,
            'last_mileage' => $this->lastKnownMileage($vehicle->id, $vehicle->odometer),
            'open_work_order' => $open === null ? null : [
                'id' => $open->id,
                'folio' => $open->folio(),
                'status' => $open->status->value,
            ],
        ];
    }

    /**
     * El kilometraje más alto que se conoce del vehículo: el odómetro de la
     * API o el de sus órdenes no canceladas. null si no hay ninguno.
     */
    public function lastKnownMileage(int $vehicleId, ?int $odometer): ?int
    {
        $fromOrders = $this->orders->highestMileageForVehicle($vehicleId);

        return match (true) {
            $fromOrders === null => $odometer,
            $odometer === null => $fromOrders,
            default => max($fromOrders, $odometer),
        };
    }
}
