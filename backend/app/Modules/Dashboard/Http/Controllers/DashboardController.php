<?php

namespace App\Modules\Dashboard\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Dashboard\Services\DashboardService;
use Illuminate\Http\JsonResponse;

/**
 * Panel: resumen del taller para cualquier usuario con sesión.
 */
class DashboardController extends Controller
{
    public function __construct(private readonly DashboardService $dashboard) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->dashboard->summary()]);
    }
}
