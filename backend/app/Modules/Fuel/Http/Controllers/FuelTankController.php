<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fuel\Http\Requests\ListFuelTanksRequest;
use App\Modules\Fuel\Http\Requests\StoreFuelTankRequest;
use App\Modules\Fuel\Http\Requests\UpdateFuelTankRequest;
use App\Modules\Fuel\Http\Resources\FuelTankResource;
use App\Modules\Fuel\Services\FuelTankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Catálogo de tanques. No hay DELETE: un tanque se desactiva con PUT.
 */
class FuelTankController extends Controller
{
    public function __construct(private readonly FuelTankService $tanks) {}

    public function index(ListFuelTanksRequest $request): AnonymousResourceCollection
    {
        return FuelTankResource::collection($this->tanks->list(
            $request->perPage(),
            $request->search(),
            $request->fuelType(),
            $request->includeInactive(),
            $request->onlyLowStock(),
        ));
    }

    public function store(StoreFuelTankRequest $request): JsonResponse
    {
        return FuelTankResource::make($this->tanks->create($request->validated()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $tank): FuelTankResource
    {
        return FuelTankResource::make($this->tanks->get($tank));
    }

    public function update(UpdateFuelTankRequest $request, int $tank): FuelTankResource
    {
        return FuelTankResource::make($this->tanks->update($tank, $request->validated()));
    }
}
