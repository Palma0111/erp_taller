<?php

namespace App\Modules\Fuel\Enums;

/**
 * Tipo de movimiento de un tanque. El valor es el que se guarda en
 * fuel_movements.type.
 */
enum FuelMovementType: string
{
    /** Llega combustible al tanque, con su costo por galón. */
    case Entry = 'entry';

    /** Corrección tras medir el tanque; suma o resta la diferencia. */
    case Adjustment = 'adjustment';

    /** Sale combustible a un vehículo de la flota (S6-T5). */
    case Dispatch = 'dispatch';

    /** Vuelve el combustible de un despacho anulado (S6-T5). */
    case Void = 'void';

    /** Nombre en español para mostrarlo. */
    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrada',
            self::Adjustment => 'Ajuste',
            self::Dispatch => 'Despacho',
            self::Void => 'Anulación',
        };
    }
}
