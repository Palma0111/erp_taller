<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Vehicles\Http\Requests\ListVehiclesRequest;
use App\Modules\Vehicles\Http\Requests\SearchVehicleRequest;
use App\Modules\Vehicles\Http\Requests\StoreVehicleRequest;
use App\Modules\Vehicles\Http\Requests\UpdateVehicleRequest;
use App\Modules\Vehicles\Http\Resources\VehicleResource;
use App\Modules\Vehicles\Services\VehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Recibe las peticiones de vehículos y delega en VehicleService.
 */
class VehicleController extends Controller
{
    public function __construct(private readonly VehicleService $vehicles) {}

    public function index(ListVehiclesRequest $request): AnonymousResourceCollection
    {
        return VehicleResource::collection(
            $this->vehicles->list($request->perPage(), $request->clientId()),
        );
    }

    public function search(SearchVehicleRequest $request): VehicleResource
    {
        return VehicleResource::make($this->vehicles->findByPlate($request->plate()));
    }

    public function store(StoreVehicleRequest $request): JsonResponse
    {
        return VehicleResource::make($this->vehicles->create($request->validated()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(int $vehicle): VehicleResource
    {
        return VehicleResource::make($this->vehicles->get($vehicle));
    }

    public function update(UpdateVehicleRequest $request, int $vehicle): VehicleResource
    {
        return VehicleResource::make($this->vehicles->update($vehicle, $request->validated()));
    }

    public function destroy(int $vehicle): Response
    {
        $this->vehicles->delete($vehicle);

        return response()->noContent();
    }
}
