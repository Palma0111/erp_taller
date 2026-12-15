<?php

namespace App\Modules\Fuel\Enums;

/** Quién inició una sincronización. El valor se guarda en fleet_sync_runs.trigger. */
enum FleetSyncTrigger: string
{
    /** fleet:sync, desde la tarea programada o la terminal. */
    case Command = 'command';

    /** El botón «Sincronizar ahora» (POST /fleet/sync). */
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Command => 'Automática',
            self::Manual => 'Manual',
        };
    }
}
