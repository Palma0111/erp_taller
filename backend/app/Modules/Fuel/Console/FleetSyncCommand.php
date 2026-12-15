<?php

namespace App\Modules\Fuel\Console;

use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Exceptions\FleetSyncInProgressException;
use App\Modules\Fuel\Services\FleetSyncService;
use Illuminate\Console\Command;

/**
 * Sincroniza la flota y los conductores con el proveedor. La tarea programada
 * lo corre cada hora (routes/console.php); también se puede correr a mano.
 */
class FleetSyncCommand extends Command
{
    protected $signature = 'fleet:sync';

    protected $description = 'Copia la flota y los conductores del proveedor a la base interna';

    public function handle(FleetSyncService $sync): int
    {
        try {
            $run = $sync->sync(FleetSyncTrigger::Command);
        } catch (FleetSyncInProgressException $e) {
            $this->warn($e->getMessage());

            return self::FAILURE;
        }

        if ($run->status === FleetSyncStatus::Failed) {
            $this->error("Sincronización #{$run->id} fallida: {$run->error}");

            return self::FAILURE;
        }

        $labels = ['vehicles' => 'Vehículos', 'drivers' => 'Conductores'];
        foreach ($labels as $key => $label) {
            $counts = $run->summary[$key];
            $this->line(sprintf(
                '%s: %d creados, %d actualizados, %d reactivados, %d desactivados, %d omitidos.',
                $label,
                $counts['created'],
                $counts['updated'],
                $counts['reactivated'],
                $counts['deactivated'],
                $counts['skipped'],
            ));
        }
        foreach ($run->skipped ?? [] as $skipped) {
            $this->warn(sprintf(
                'Omitido %s %s: %s',
                $skipped['type'] === 'vehicle' ? 'el vehículo' : 'el conductor',
                $skipped['external_id'] ?? '(sin identificador)',
                implode(' ', $skipped['problems']),
            ));
        }
        $this->info("Sincronización #{$run->id} correcta.");

        return self::SUCCESS;
    }
}
