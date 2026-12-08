<?php

use App\Modules\Clients\Http\Controllers\ClientController;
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
| Módulo de clientes
| La actualización es solo PUT (reemplazo completo); no se expone PATCH.
*/
Route::apiResource('clients', ClientController::class)
    ->except('update')
    ->whereNumber('client');
Route::put('clients/{client}', [ClientController::class, 'update'])
    ->whereNumber('client')
    ->name('clients.update');
