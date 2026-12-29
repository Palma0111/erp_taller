<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fuel\Http\Requests\ListFuelDispatchesRequest;
use App\Modules\Fuel\Http\Requests\StoreFuelDispatchRequest;
use App\Modules\Fuel\Http\Requests\VoidFuelDispatchRequest;
use App\Modules\Fuel\Http\Resources\FuelDispatchResource;
use App\Modules\Fuel\Services\FuelDispatchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Despachos de combustible. No hay PUT ni DELETE: un despacho mal capturado
 * se anula, el mismo día, y se registra otro.
 */
class FuelDispatchController extends Controller
{
    public function __construct(private readonly FuelDispatchService $dispatches) {}

    public function index(ListFuelDispatchesRequest $request): AnonymousResourceCollection
    {
        return FuelDispatchResource::collection($this->dispatches->list(
            $request->perPage(),
            $request->from(),
            $request->to(),
            $request->fleetVehicleId(),
            $request->driverId(),
            $request->tankId(),
            $request->voided(),
            $request->unusualReadings(),
        ));
    }

    /**
     * 201 con el despacho y sus avisos (warnings), que no impiden guardarlo.
     */
    public function store(StoreFuelDispatchRequest $request): JsonResponse
    {
        $result = $this->dispatches->dispatch($request->dispatchData(), $request->user()->id);

        return FuelDispatchResource::make($result->dispatch)
            ->additional(['warnings' => $result->warnings])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $dispatch): FuelDispatchResource
    {
        return FuelDispatchResource::make($this->dispatches->get($dispatch));
    }

    public function void(VoidFuelDispatchRequest $request, int $dispatch): FuelDispatchResource
    {
        return FuelDispatchResource::make($this->dispatches->void($dispatch, $request->reason(), $request->user()->id));
    }
}
