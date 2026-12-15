<?php

namespace App\Modules\Fuel\Enums;

/**
 * De dónde viene un despacho. El valor es el que se guarda en
 * fuel_dispatches.source.
 */
enum FuelDispatchSource: string
{
    /** Lo capturó el despachador. */
    case Manual = 'manual';

    /** Lo envió la bomba (fase posterior). */
    case Pump = 'pump';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Pump => 'Bomba',
        };
    }
}
