<?php

namespace App\Modules\Fuel\Enums;

/** Por quién se agrupa el reporte de consumo. */
enum ConsumptionGroup: string
{
    case Vehicle = 'vehicle';
    case Driver = 'driver';
}
