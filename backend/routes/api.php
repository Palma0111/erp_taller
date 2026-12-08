<?php

use App\Modules\Clients\Http\Controllers\ClientController;
use App\Modules\Vehicles\Http\Controllers\VehicleController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Autenticación (Sanctum). Las rutas de negocio aún son públicas hasta que
| se decida cuándo entra la autenticación de usuarios.
*/
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

/*
| En los módulos, la actualización es solo PUT (reemplazo completo); no se
| expone PATCH. Los ids de ruta son numéricos.
*/

/*
| Módulo de clientes
*/
Route::apiResource('clients', ClientController::class)
    ->except('update')
    ->whereNumber('client');
Route::put('clients/{client}', [ClientController::class, 'update'])
    ->whereNumber('client')
    ->name('clients.update');

/*
| Módulo de vehículos
| La búsqueda se registra antes que el recurso para que "search" no se
| interprete como un id.
*/
Route::get('vehicles/search', [VehicleController::class, 'search'])
    ->name('vehicles.search');
Route::apiResource('vehicles', VehicleController::class)
    ->except('update')
    ->whereNumber('vehicle');
Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])
    ->whereNumber('vehicle')
    ->name('vehicles.update');
