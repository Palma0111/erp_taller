<?php

namespace App\Modules\Auth\Enums;

/**
 * Rol de un usuario. El valor es el que se guarda en users.role.
 *
 * permissions() es la matriz de permisos: el único lugar donde se decide
 * qué puede ver y hacer cada rol.
 */
enum Role: string
{
    case Admin = 'admin';
    case Reception = 'reception';
    case Mechanic = 'mechanic';
    case InventoryManager = 'inventory_manager';
    case FuelDispatcher = 'fuel_dispatcher';

    /** Qué hace el rol, en una línea, para elegirlo al crear un usuario. */
    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Todo el sistema, incluidos los datos del taller y los usuarios.',
            self::Reception => 'Órdenes de la flota: las abre, les agrega líneas, las entrega y las cancela. Consulta el inventario.',
            self::Mechanic => 'Diagnostica las órdenes y las inicia y termina.',
            self::InventoryManager => 'Productos y existencias: entradas y ajustes por conteo; también entradas y ajustes de los tanques de combustible.',
            self::FuelDispatcher => 'Despacha combustible a los vehículos de la flota y registra las entradas y ajustes de los tanques.',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Reception => 'Recepción',
            self::Mechanic => 'Mecánico',
            self::InventoryManager => 'Encargado de inventario',
            self::FuelDispatcher => 'Despachador de combustible',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::Reception => [
                Permission::FleetView,
                Permission::WorkOrdersView,
                // Busca productos al agregar líneas a una orden.
                Permission::ProductsView,
                Permission::WorkOrdersManage,
                Permission::WorkOrdersDiagnose,
                Permission::WorkOrdersProgress,
                Permission::WorkOrdersClose,
                Permission::WorkOrdersItems,
            ],
            self::Mechanic => [
                // La ficha del vehículo trae su historial de órdenes.
                Permission::FleetView,
                Permission::WorkOrdersView,
                Permission::WorkOrdersDiagnose,
                Permission::WorkOrdersProgress,
            ],
            self::InventoryManager => [
                Permission::ProductsView,
                // Los reportes de combustible son por vehículo y por conductor.
                Permission::FleetView,
                Permission::FuelView,
                Permission::ProductsManage,
                Permission::StockManage,
                Permission::FuelStock,
                Permission::FuelCosts,
            ],
            self::FuelDispatcher => [
                // Elige el vehículo y el conductor de cada despacho.
                Permission::FleetView,
                Permission::FuelView,
                Permission::FuelDispatch,
                Permission::FuelStock,
            ],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Valores guardados, para validar.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role): string => $role->value, self::cases());
    }
}
