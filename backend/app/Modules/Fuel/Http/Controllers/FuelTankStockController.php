<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fuel\Http\Requests\AdjustFuelStockRequest;
use App\Modules\Fuel\Http\Requests\ListFuelMovementsRequest;
use App\Modules\Fuel\Http\Requests\RegisterFuelEntryRequest;
use App\Modules\Fuel\Http\Resources\FuelMovementResource;
use App\Modules\Fuel\Http\Resources\FuelTankResource;
use App\Modules\Fuel\Services\FuelStockService;
use App\Modules\Fuel\Services\FuelTankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Entradas, ajustes e historial de un tanque. Las entradas y los ajustes
 * responden con el tanque, para devolver la existencia y el costo promedio
 * nuevos.
 */
class FuelTankStockController extends Controller
{
    public function __construct(
        private readonly FuelStockService $stock,
        private readonly FuelTankService $tanks,
    ) {}

    public function storeEntry(RegisterFuelEntryRequest $request, int $tank): JsonResponse
    {
        $this->stock->registerEntry(
            $tank,
            $request->gallons(),
            $request->unitCost(),
            $request->supplier(),
            $request->invoiceNumber(),
            $request->user()->id,
        );

        return FuelTankResource::make($this->tanks->get($tank))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * 201 si registró un movimiento; 200 si la medición coincidía con la existencia.
     */
    public function storeAdjustment(AdjustFuelStockRequest $request, int $tank): JsonResponse
    {
        $movement = $this->stock->adjust(
            $tank,
            $request->measuredStock(),
            $request->reason(),
            $request->user()->id,
        );

        return FuelTankResource::make($this->tanks->get($tank))
            ->response()
            ->setStatusCode($movement === null ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function movements(ListFuelMovementsRequest $request, int $tank): AnonymousResourceCollection
    {
        return FuelMovementResource::collection($this->tanks->movements($tank, $request->perPage(), $request->type()));
    }
}
