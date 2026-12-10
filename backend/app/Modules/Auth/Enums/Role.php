<?php

namespace App\Modules\Auth\Enums;

/**
 * Rol de un usuario. El valor es el que se guarda en users.role.
 *
 * permissions() es la matriz de permisos: el único lugar donde se decide
 * qué puede hacer cada rol.
 */
enum Role: string
{
    case Admin = 'admin';
    case Reception = 'reception';
    case Mechanic = 'mechanic';
    case InventoryManager = 'inventory_manager';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrador',
            self::Reception => 'Recepción',
            self::Mechanic => 'Mecánico',
            self::InventoryManager => 'Encargado de inventario',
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
                Permission::ClientsManage,
                Permission::VehiclesManage,
                Permission::WorkOrdersManage,
                Permission::WorkOrdersDiagnose,
                Permission::WorkOrdersProgress,
                Permission::WorkOrdersClose,
                Permission::WorkOrdersItems,
            ],
            self::Mechanic => [
                Permission::WorkOrdersDiagnose,
                Permission::WorkOrdersProgress,
            ],
            self::InventoryManager => [
                Permission::ProductsManage,
                Permission::StockManage,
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
