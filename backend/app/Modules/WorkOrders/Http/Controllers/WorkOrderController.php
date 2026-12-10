<?php

namespace App\Modules\WorkOrders\Http\Controllers;

use App\Http\Controllers\Controller;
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

    public function update(UpdateWorkOrderRequest $request, int $workOrder): WorkOrderResource
    {
        return WorkOrderResource::make($this->orders->update($workOrder, $request->validated()));
    }

    public function changeStatus(ChangeWorkOrderStatusRequest $request, int $workOrder): WorkOrderResource
    {
        return WorkOrderResource::make($this->orders->changeStatus($workOrder, $request->status(), $request->user()->id));
    }
}
