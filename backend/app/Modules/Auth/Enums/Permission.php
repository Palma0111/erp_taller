<?php

namespace App\Modules\Auth\Enums;

/**
 * Lo que no todos los roles pueden ver o hacer. Los permisos .view abren un
 * módulo para consultarlo; los demás permiten cambiar sus datos. Un rol con
 * una acción de un módulo necesita también su .view.
 *
 * Cada valor se registra como Gate (AppServiceProvider) y las rutas lo piden
 * con ->can(). El frontend recibe la lista en GET /auth/me.
 */
enum Permission: string
{
    /**
     * Ver la flota, sus conductores y las sincronizaciones, y buscar un
     * vehículo por placa. La flota viene de la API: nadie la crea ni la borra.
     */
    case FleetView = 'fleet.view';

    /** Ver las órdenes de trabajo. */
    case WorkOrdersView = 'work_orders.view';

    /** Ver el catálogo, las existencias y sus movimientos. */
    case ProductsView = 'products.view';

    /** Ver tanques, despachos y reportes de combustible. */
    case FuelView = 'fuel.view';

    /** Abrir órdenes y editar todos sus datos. */
    case WorkOrdersManage = 'work_orders.manage';

    /** Editar solo el diagnóstico y las notas de una orden. */
    case WorkOrdersDiagnose = 'work_orders.diagnose';

    /** Iniciar y terminar órdenes. */
    case WorkOrdersProgress = 'work_orders.progress';

    /** Entregar y cancelar órdenes. */
    case WorkOrdersClose = 'work_orders.close';

    /** Agregar, editar y quitar líneas de una orden. */
    case WorkOrdersItems = 'work_orders.items';

    /** Crear, editar, desactivar y reactivar productos del catálogo. */
    case ProductsManage = 'products.manage';

    /** Registrar entradas y ajustes por conteo. */
    case StockManage = 'stock.manage';

    /** Editar los datos del taller. */
    case SettingsManage = 'settings.manage';

    /** Gestionar usuarios. */
    case UsersManage = 'users.manage';

    /** Registrar despachos de combustible. */
    case FuelDispatch = 'fuel.dispatch';

    /** Registrar entradas de combustible y ajustes por medición del tanque. */
    case FuelStock = 'fuel.stock';

    /**
     * Administrar tanques, sincronizar la flota, editar los datos propios de
     * vehículos y conductores, y anular despachos.
     */
    case FuelManage = 'fuel.manage';

    /** Ver lo que cuesta el combustible: costo por galón, totales y valor de la existencia. */
    case FuelCosts = 'fuel.costs';
}
