<?php

namespace App\Modules\WorkOrders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Enums\Permission;
use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Modules\WorkOrders\Http\Requests\ChangeWorkOrderStatusRequest;
use App\Modules\WorkOrders\Http\Requests\ListWorkOrdersRequest;
use App\Modules\WorkOrders\Http\Requests\StoreWorkOrderRequest;
use App\Modules\WorkOrders\Http\Requests\UpdateWorkOrderRequest;
use App\Modules\WorkOrders\Http\Resources\WorkOrderResource;
use App\Modules\WorkOrders\Http\Resources\WorkOrderSummaryResource;
use App\Modules\WorkOrders\Services\WorkOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Recibe las peticiones de órdenes de trabajo y delega en WorkOrderService.
 * Las órdenes no se borran: se cancelan con un cambio de estado.
 */
class WorkOrderController extends Controller
{
    public function __construct(private readonly WorkOrderService $orders) {}

    public function index(ListWorkOrdersRequest $request): AnonymousResourceCollection
    {
        return WorkOrderSummaryResource::collection(
            $this->orders->list($request->perPage(), $request->status(), $request->vehicleId()),
        );
    }

    public function store(StoreWorkOrderRequest $request): JsonResponse
    {
        return WorkOrderResource::make($this->orders->create($request->validated(), $request->user()->id))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $workOrder): WorkOrderResource
    {
        return WorkOrderResource::make($this->orders->get($workOrder));
    }

    /**
     * La ruta pide al menos el permiso de diagnóstico; sin el de gestión, solo
     * cambian el diagnóstico y las notas.
     */
    public function update(UpdateWorkOrderRequest $request, int $workOrder): WorkOrderResource
    {
        $order = $request->user()->can(Permission::WorkOrdersManage->value)
            ? $this->orders->update($workOrder, $request->validated())
            : $this->orders->updateDiagnosis($workOrder, $request->validated());

        return WorkOrderResource::make($order);
    }

    public function changeStatus(ChangeWorkOrderStatusRequest $request, int $workOrder): WorkOrderResource
    {
        $status = $request->status();
        Gate::authorize(self::permissionToMoveTo($status)->value);

        return WorkOrderResource::make($this->orders->changeStatus($workOrder, $status, $request->user()->id));
    }

    /** Iniciar y terminar es parte del trabajo; entregar y cancelar cierran la orden. */
    private static function permissionToMoveTo(WorkOrderStatus $status): Permission
    {
        return match ($status) {
            WorkOrderStatus::InProgress, WorkOrderStatus::Completed => Permission::WorkOrdersProgress,
            WorkOrderStatus::Delivered, WorkOrderStatus::Cancelled => Permission::WorkOrdersClose,
            // Nunca es un destino válido; la regla de transiciones lo rechaza.
            WorkOrderStatus::Received => Permission::WorkOrdersManage,
        };
    }
}
