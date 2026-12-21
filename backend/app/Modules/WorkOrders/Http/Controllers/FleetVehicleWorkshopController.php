<?php

namespace App\Modules\WorkOrders\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\WorkOrders\Services\WorkOrderService;
use Illuminate\Http\JsonResponse;

/**
 * El taller visto desde un vehículo de la flota: lo que su ficha necesita
 * para abrirle una orden. Vive en el módulo de órdenes para que Combustible
 * no dependa del taller.
 */
class FleetVehicleWorkshopController extends Controller
{
    public function __construct(private readonly WorkOrderService $orders) {}

    public function show(int $fleetVehicle): JsonResponse
    {
        return response()->json(['data' => $this->orders->workshopStatus($fleetVehicle)]);
    }
}
