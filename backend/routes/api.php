<?php

use App\Modules\Auth\Enums\Permission;
use App\Modules\Auth\Http\Controllers\AccountController;
use App\Modules\Auth\Http\Controllers\AuthController;
use App\Modules\Auth\Http\Controllers\SimulatedRoleController;
use App\Modules\Auth\Http\Controllers\UserController;
use App\Modules\Clients\Http\Controllers\ClientController;
use App\Modules\Dashboard\Http\Controllers\DashboardController;
use App\Modules\Fuel\Http\Controllers\DriverController;
use App\Modules\Fuel\Http\Controllers\FleetSyncController;
use App\Modules\Fuel\Http\Controllers\FleetVehicleController;
use App\Modules\Fuel\Http\Controllers\FuelDispatchController;
use App\Modules\Fuel\Http\Controllers\FuelReportController;
use App\Modules\Fuel\Http\Controllers\FuelTankController;
use App\Modules\Fuel\Http\Controllers\FuelTankStockController;
use App\Modules\Inventory\Http\Controllers\ProductController;
use App\Modules\Inventory\Http\Controllers\ProductStockController;
use App\Modules\Settings\Http\Controllers\WorkshopSettingsController;
use App\Modules\Vehicles\Http\Controllers\VehicleController;
use App\Modules\WorkOrders\Http\Controllers\WorkOrderController;
use App\Modules\WorkOrders\Http\Controllers\WorkOrderItemController;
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
        Route::get('me', [AuthController::class, 'me'])->middleware(['active', 'simulated-role'])->name('me');
        // Mi cuenta: cada usuario cambia su contraseña indicando la actual.
        Route::put('password', [AccountController::class, 'changePassword'])->middleware('active')->name('password');

        // Simular un rol: solo la cuenta root, también mientras simula.
        Route::middleware(['active', 'simulated-role'])->group(function () {
            Route::put('simulated-role', [SimulatedRoleController::class, 'update'])->name('simulated-role.update');
            Route::delete('simulated-role', [SimulatedRoleController::class, 'destroy'])->name('simulated-role.destroy');
        });
    });
});

/*
| Rutas de negocio: todas exigen sesión. Sin ella responden 401 UNAUTHENTICATED;
| un usuario desactivado, 401 ACCOUNT_DISABLED.
|
| Cada módulo pide su permiso de ver (.view) en todas sus rutas, y lo que
| modifica datos pide además el suyo con ->can(): sin ellos responde
| 403 FORBIDDEN. La matriz de permisos vive en Role::permissions().
*/
Route::middleware(['auth:sanctum', 'active', 'simulated-role'])->group(function () {
    /*
    | En los módulos, la actualización es solo PUT (reemplazo completo); no se
    | expone PATCH. Los ids de ruta son numéricos.
    */

    /*
    | Panel: para todos los roles, cada uno con los indicadores de sus módulos.
    */
    Route::get('dashboard', [DashboardController::class, 'show'])->name('dashboard');

    /*
    | Usuarios: solo el administrador. No hay DELETE: un usuario se desactiva
    | con PUT. La contraseña de otro usuario se asigna en su propia ruta.
    */
    Route::prefix('users')->name('users.')->whereNumber('user')
        ->middleware('can:'.Permission::UsersManage->value)
        ->group(function () {
            Route::get('/', [UserController::class, 'index'])->name('index');
            Route::get('roles', [UserController::class, 'roles'])->name('roles');
            Route::post('/', [UserController::class, 'store'])->name('store');
            Route::get('{user}', [UserController::class, 'show'])->name('show');
            Route::put('{user}', [UserController::class, 'update'])->name('update');
            Route::put('{user}/password', [UserController::class, 'setPassword'])->name('password');
        });

    /*
    | Datos del taller: una sola fila, que existe desde la migración. No hay
    | POST ni DELETE.
    */
    Route::prefix('settings')->name('settings.')->group(function () {
        Route::get('workshop', [WorkshopSettingsController::class, 'show'])->name('workshop.show');
        Route::put('workshop', [WorkshopSettingsController::class, 'update'])
            ->can(Permission::SettingsManage->value)
            ->name('workshop.update');
    });

    /*
    | Módulo de clientes
    */
    Route::middleware('can:'.Permission::ClientsView->value)->group(function () {
        Route::apiResource('clients', ClientController::class)
            ->except('update')
            ->middlewareFor(['store', 'destroy'], 'can:'.Permission::ClientsManage->value)
            ->whereNumber('client');
        Route::put('clients/{client}', [ClientController::class, 'update'])
            ->can(Permission::ClientsManage->value)
            ->whereNumber('client')
            ->name('clients.update');
    });

    /*
    | Módulo de vehículos
    | La búsqueda se registra antes que el recurso para que "search" no se
    | interprete como un id.
    */
    Route::middleware('can:'.Permission::VehiclesView->value)->group(function () {
        Route::get('vehicles/search', [VehicleController::class, 'search'])
            ->name('vehicles.search');
        Route::apiResource('vehicles', VehicleController::class)
            ->except('update')
            ->middlewareFor(['store', 'destroy'], 'can:'.Permission::VehiclesManage->value)
            ->whereNumber('vehicle');
        Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])
            ->can(Permission::VehiclesManage->value)
            ->whereNumber('vehicle')
            ->name('vehicles.update');
    });

    /*
    | Módulo de órdenes de trabajo
    | No hay DELETE: las órdenes se cancelan con un cambio de estado.
    | Editar pide al menos el permiso de diagnóstico: quien solo tiene ese
    | permiso cambia el diagnóstico y las notas, nada más (lo revisa el
    | controlador). El permiso de un cambio de estado depende del estado al que va.
    */
    Route::prefix('work-orders')->name('work-orders.')->whereNumber(['workOrder', 'item'])
        ->middleware('can:'.Permission::WorkOrdersView->value)
        ->group(function () {
            Route::get('/', [WorkOrderController::class, 'index'])->name('index');
            Route::post('/', [WorkOrderController::class, 'store'])
                ->can(Permission::WorkOrdersManage->value)
                ->name('store');
            Route::get('{workOrder}', [WorkOrderController::class, 'show'])->name('show');
            Route::put('{workOrder}', [WorkOrderController::class, 'update'])
                ->can(Permission::WorkOrdersDiagnose->value)
                ->name('update');
            Route::post('{workOrder}/status', [WorkOrderController::class, 'changeStatus'])->name('status');

            // Las líneas responden con la orden completa, para devolver el total recalculado.
            Route::middleware('can:'.Permission::WorkOrdersItems->value)->group(function () {
                Route::post('{workOrder}/items', [WorkOrderItemController::class, 'store'])->name('items.store');
                Route::put('{workOrder}/items/{item}', [WorkOrderItemController::class, 'update'])->name('items.update');
                Route::delete('{workOrder}/items/{item}', [WorkOrderItemController::class, 'destroy'])->name('items.destroy');
            });
        });

    /*
    | Módulo de inventario
    | No hay DELETE: un producto se desactiva con PUT. La existencia y el costo
    | no se editan aquí; cambian con entradas, ajustes y las líneas de las órdenes.
    */
    Route::prefix('products')->name('products.')->whereNumber('product')
        ->middleware('can:'.Permission::ProductsView->value)
        ->group(function () {
            Route::get('/', [ProductController::class, 'index'])->name('index');
            Route::post('/', [ProductController::class, 'store'])
                ->can(Permission::ProductsManage->value)
                ->name('store');
            Route::get('{product}', [ProductController::class, 'show'])->name('show');
            Route::put('{product}', [ProductController::class, 'update'])
                ->can(Permission::ProductsManage->value)
                ->name('update');

            Route::middleware('can:'.Permission::StockManage->value)->group(function () {
                Route::post('{product}/entries', [ProductStockController::class, 'storeEntry'])->name('entries.store');
                Route::post('{product}/adjustments', [ProductStockController::class, 'storeAdjustment'])->name('adjustments.store');
            });
            Route::get('{product}/movements', [ProductStockController::class, 'movements'])->name('movements.index');
        });

    /*
    | Flota y conductores del combustible: copias del proveedor de la flota.
    | No se crean ni se borran aquí; los trae la sincronización. El PATCH de un
    | vehículo es la excepción a «solo PUT»: cambia únicamente los datos propios
    | del ERP que se envían, porque los demás son del proveedor.
    */
    Route::prefix('fleet')->name('fleet.')->whereNumber('fleetVehicle')
        ->middleware('can:'.Permission::FuelView->value)
        ->group(function () {
            Route::post('sync', [FleetSyncController::class, 'store'])
                ->can(Permission::FuelManage->value)
                ->name('sync');
            Route::get('sync-runs', [FleetSyncController::class, 'index'])->name('sync-runs.index');

            Route::get('vehicles', [FleetVehicleController::class, 'index'])->name('vehicles.index');
            Route::get('vehicles/{fleetVehicle}', [FleetVehicleController::class, 'show'])->name('vehicles.show');
            Route::patch('vehicles/{fleetVehicle}', [FleetVehicleController::class, 'update'])
                ->can(Permission::FuelManage->value)
                ->name('vehicles.update');

            Route::get('drivers', [DriverController::class, 'index'])->name('drivers.index');
        });

    /*
    | Tanques de combustible
    | No hay DELETE: un tanque se desactiva con PUT. La existencia y el costo
    | promedio no se editan aquí; cambian con entradas, ajustes y despachos.
    */
    Route::prefix('fuel/tanks')->name('fuel.tanks.')->whereNumber('tank')
        ->middleware('can:'.Permission::FuelView->value)
        ->group(function () {
            Route::get('/', [FuelTankController::class, 'index'])->name('index');
            Route::post('/', [FuelTankController::class, 'store'])
                ->can(Permission::FuelManage->value)
                ->name('store');
            Route::get('{tank}', [FuelTankController::class, 'show'])->name('show');
            Route::put('{tank}', [FuelTankController::class, 'update'])
                ->can(Permission::FuelManage->value)
                ->name('update');

            Route::middleware('can:'.Permission::FuelStock->value)->group(function () {
                Route::post('{tank}/entries', [FuelTankStockController::class, 'storeEntry'])->name('entries.store');
                Route::post('{tank}/adjustments', [FuelTankStockController::class, 'storeAdjustment'])->name('adjustments.store');
            });
            Route::get('{tank}/movements', [FuelTankStockController::class, 'movements'])->name('movements.index');
        });

    /*
    | Despachos de combustible
    | No hay PUT ni DELETE: un despacho mal capturado se anula, el mismo día
    | en la zona horaria del taller, y sus galones vuelven al tanque.
    */
    Route::prefix('fuel/dispatches')->name('fuel.dispatches.')->whereNumber('dispatch')
        ->middleware('can:'.Permission::FuelView->value)
        ->group(function () {
            Route::get('/', [FuelDispatchController::class, 'index'])->name('index');
            Route::post('/', [FuelDispatchController::class, 'store'])
                ->can(Permission::FuelDispatch->value)
                ->name('store');
            Route::get('{dispatch}', [FuelDispatchController::class, 'show'])->name('show');
            Route::post('{dispatch}/void', [FuelDispatchController::class, 'void'])
                ->can(Permission::FuelManage->value)
                ->name('void');
        });

    /*
    | Reportes de combustible
    | Piden el período (from y to); con format=csv se descargan.
    */
    Route::prefix('fuel/reports')->name('fuel.reports.')
        ->middleware('can:'.Permission::FuelView->value)
        ->group(function () {
            Route::get('consumption', [FuelReportController::class, 'consumption'])->name('consumption');
            Route::get('efficiency', [FuelReportController::class, 'efficiency'])->name('efficiency');
            Route::get('reconciliation', [FuelReportController::class, 'reconciliation'])->name('reconciliation');
        });
});
