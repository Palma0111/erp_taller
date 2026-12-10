<?php

namespace App\Modules\Inventory\Enums;

/**
 * Tipo de movimiento de inventario. El valor es el que se guarda en
 * stock_movements.type.
 */
enum StockMovementType: string
{
    /** Llegan piezas al taller, con su costo. */
    case Entry = 'entry';

    /** Corrección tras un conteo físico; suma o resta la diferencia. */
    case Adjustment = 'adjustment';

    /** La pieza se agrega a una orden de trabajo. */
    case WorkOrderOut = 'work_order_out';

    /** La pieza vuelve: se quitó de la orden o la orden se canceló. */
    case WorkOrderReturn = 'work_order_return';

    /** Nombre en español para mostrarlo. */
    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrada',
            self::Adjustment => 'Ajuste',
            self::WorkOrderOut => 'Salida a orden',
            self::WorkOrderReturn => 'Devolución de orden',
        };
    }
}
