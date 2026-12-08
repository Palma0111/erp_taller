<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Clients\Http\Controllers\ClientController;
use App\Modules\Vehicles\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

/*
| Autenticación: sesión por cookie de Sanctum. El frontend pide primero
| GET /sanctum/csrf-cookie (ruta de Sanctum) y luego inicia sesión.
| El login admite 5 intentos por minuto por correo e IP (AppServiceProvider).
*/
Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('me', [AuthController::class, 'me'])->name('me');
    });
});

/*
| Rutas de negocio: todas exigen sesión. Sin ella responden 401 UNAUTHENTICATED.
*/
Route::middleware('auth:sanctum')->group(function () {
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
});
