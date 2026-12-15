<?php

namespace App\Modules\Fuel\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Http\Requests\ListFleetSyncRunsRequest;
use App\Modules\Fuel\Http\Resources\FleetSyncRunResource;
use App\Modules\Fuel\Services\FleetService;
use App\Modules\Fuel\Services\FleetSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * «Sincronizar ahora» y la bitácora de sincronizaciones.
 */
class FleetSyncController extends Controller
{
    /**
     * Sincroniza en el momento. Responde 200 con el resultado, también si el
     * proveedor falló (status failed y su error): la petición se atendió.
     */
    public function store(Request $request, FleetSyncService $sync): JsonResponse
    {
        $run = $sync->sync(FleetSyncTrigger::Manual, $request->user());

        // La corrida se acaba de crear, pero lo que se pide es una acción, no
        // un recurso nuevo: 200, no 201.
        return FleetSyncRunResource::make($run->load('triggeredBy'))
            ->response()
            ->setStatusCode(Response::HTTP_OK);
    }

    public function index(ListFleetSyncRunsRequest $request, FleetService $fleet): AnonymousResourceCollection
    {
        return FleetSyncRunResource::collection($fleet->listSyncRuns($request->perPage()));
    }
}
