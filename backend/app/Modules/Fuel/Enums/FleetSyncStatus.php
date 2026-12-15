<?php

namespace App\Modules\Fuel\Enums;

/** Cómo terminó una sincronización. El valor se guarda en fleet_sync_runs.status. */
enum FleetSyncStatus: string
{
    case Running = 'running';
    case Succeeded = 'succeeded';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'En curso',
            self::Succeeded => 'Correcta',
            self::Failed => 'Fallida',
        };
    }
}
