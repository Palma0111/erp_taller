<?php

namespace App\Modules\WorkOrders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\WorkOrders\Http\Requests\SaveWorkOrderItemRequest;
use App\Modules\WorkOrders\Http\Resources\WorkOrderResource;
use App\Modules\WorkOrders\Services\WorkOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Líneas de una orden. Cada respuesta trae la orden completa, no solo la
 * línea: así el frontend recibe el total recalculado sin pedirla otra vez.
 */
class WorkOrderItemController extends Controller
{
    public function __construct(private readonly WorkOrderService $orders) {}

    public function store(SaveWorkOrderItemRequest $request, int $workOrder): JsonResponse
    {
        $this->orders->addItem($workOrder, $request->validated(), $request->user()->id);

        return WorkOrderResource::make($this->orders->get($workOrder))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(SaveWorkOrderItemRequest $request, int $workOrder, int $item): WorkOrderResource
    {
        $this->orders->updateItem($workOrder, $item, $request->validated(), $request->user()->id);

        return WorkOrderResource::make($this->orders->get($workOrder));
    }

    public function destroy(Request $request, int $workOrder, int $item): WorkOrderResource
    {
        $this->orders->removeItem($workOrder, $item, $request->user()->id);

        return WorkOrderResource::make($this->orders->get($workOrder));
    }
}
