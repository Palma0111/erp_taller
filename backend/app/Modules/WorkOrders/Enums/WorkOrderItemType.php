<?php

namespace App\Modules\WorkOrders\Enums;

/**
 * Tipo de línea de una orden de trabajo. El valor es el que se guarda en
 * work_order_items.type. Las líneas nuevas son repuestos: la mano de obra ya no
 * se agrega y solo queda en las órdenes que la tenían.
 */
enum WorkOrderItemType: string
{
    case Labor = 'labor';
    case Part = 'part';

    /** Nombre en español para mostrarlo. */
    public function label(): string
    {
        return match ($this) {
            self::Labor => 'Mano de obra',
            self::Part => 'Repuesto',
        };
    }
}
