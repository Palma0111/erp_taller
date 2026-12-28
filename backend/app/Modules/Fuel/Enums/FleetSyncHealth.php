<?php

namespace App\Modules\Fuel\Enums;

/** Si la copia de la flota está al día, para avisarlo en el Panel. */
enum FleetSyncHealth: string
{
    case Ok = 'ok';

    /** La última sincronización terminada falló. */
    case Failed = 'failed';

    /** La última terminada tiene más horas que fleet.stale_after_hours. */
    case Stale = 'stale';

    /** Ninguna ha terminado todavía. */
    case Never = 'never';
}
