<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fuel\Http\Requests\ListDriversRequest;
use App\Modules\Fuel\Http\Resources\DriverResource;
use App\Modules\Fuel\Services\FleetService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Conductores, de solo lectura: los trae la sincronización. */
class DriverController extends Controller
{
    public function __construct(private readonly FleetService $fleet) {}

    public function index(ListDriversRequest $request): AnonymousResourceCollection
    {
        return DriverResource::collection($this->fleet->listDrivers(
            $request->perPage(),
            $request->search(),
            $request->includeInactive(),
        ));
    }
}
