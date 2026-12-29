<?php

namespace Database\Seeders;

use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Services\FleetSyncService;
use Illuminate\Database\Seeder;

/**
 * La flota no se captura: este seeder corre una sincronización con el
 * proveedor configurado (el simulado, por defecto) y deja su registro en la
 * bitácora, igual que fleet:sync.
 */
class FleetSeeder extends Seeder
{
    public function run(FleetSyncService $sync): void
    {
        $run = $sync->sync(FleetSyncTrigger::Command);

        if ($run->status === FleetSyncStatus::Failed) {
            $this->command?->warn("FleetSeeder: la sincronización falló: {$run->error}");
        }
    }
}
