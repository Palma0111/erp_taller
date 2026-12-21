<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fuel\Http\Requests\ListFleetVehiclesRequest;
use App\Modules\Fuel\Http\Requests\SearchFleetVehicleRequest;
use App\Modules\Fuel\Http\Requests\UpdateFleetVehicleRequest;
use App\Modules\Fuel\Http\Resources\FleetVehicleResource;
use App\Modules\Fuel\Services\FleetService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Vehículos de la flota. No se crean ni se borran aquí: los trae la
 * sincronización. Solo se editan los datos propios del ERP.
 */
class FleetVehicleController extends Controller
{
    public function __construct(private readonly FleetService $fleet) {}

    public function index(ListFleetVehiclesRequest $request): AnonymousResourceCollection
    {
        return FleetVehicleResource::collection($this->fleet->listVehicles(
            $request->perPage(),
            $request->search(),
            $request->includeInactive(),
            $request->fuelType(),
        ));
    }

    public function search(SearchFleetVehicleRequest $request): FleetVehicleResource
    {
        return FleetVehicleResource::make($this->fleet->findVehicleByPlate($request->plate()));
    }

    public function show(int $fleetVehicle): FleetVehicleResource
    {
        return FleetVehicleResource::make($this->fleet->getVehicle($fleetVehicle));
    }

    public function update(UpdateFleetVehicleRequest $request, int $fleetVehicle): FleetVehicleResource
    {
        return FleetVehicleResource::make($this->fleet->updateVehicle($fleetVehicle, $request->validated()));
    }
}
