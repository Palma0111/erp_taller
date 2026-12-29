<?php

namespace App\Modules\Fuel\Services;

use App\Models\User;
use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Exceptions\FleetProviderUnavailableException;
use App\Modules\Fuel\Exceptions\FleetSyncInProgressException;
use App\Modules\Fuel\Integrations\FleetDriverData;
use App\Modules\Fuel\Integrations\FleetProvider;
use App\Modules\Fuel\Integrations\FleetVehicleData;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Repositories\FleetRepository;
use App\Shared\Support\PlateNormalizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copia la flota y los conductores del proveedor a las tablas internas.
 *
 * | Caso                                   | Qué hace                         |
 * |----------------------------------------|----------------------------------|
 * | Registro nuevo                         | Lo crea                          |
 * | Registro que cambió (huella distinta)  | Lo actualiza                     |
 * | Registro que viene inactivo o no viene | Lo desactiva; nunca lo borra     |
 * | Registro inactivo que vuelve activo    | Lo reactiva                      |
 * | Registro inválido                      | Lo omite, sin tocar su copia, y lo anota |
 * | El proveedor falla                     | No cambia nada y anota el error  |
 * | No viene ningún vehículo (o conductor) | Igual, si hay copias activas     |
 *
 * Los datos propios del ERP (capacidad local del tanque y rendimiento
 * esperado) nunca se tocan. Todo se guarda en una transacción, y un candado
 * impide que corran dos sincronizaciones a la vez.
 */
class FleetSyncService
{
    public const LOCK_NAME = 'fleet-sync';

    /** Segundos que dura el candado si el proceso muere sin soltarlo. */
    public const LOCK_SECONDS = 600;

    private const EMPTY_COUNTS = ['created' => 0, 'updated' => 0, 'reactivated' => 0, 'deactivated' => 0, 'skipped' => 0];

    /** Largos de las columnas: lo que no cabe se recorta, salvo la llave. */
    private const EXTERNAL_ID_MAX = 64;

    private const PLATE_MAX = 15;

    /** @var list<array{type: string, external_id: ?string, problems: list<string>}> */
    private array $skipped = [];

    public function __construct(
        private readonly FleetProvider $provider,
        private readonly FleetRepository $fleet,
    ) {}

    /**
     * Corre una sincronización y devuelve su registro en la bitácora: correcta,
     * o fallida si el proveedor no respondió o no se pudo guardar.
     *
     * @throws FleetSyncInProgressException
     */
    public function sync(FleetSyncTrigger $trigger, ?User $user = null): FleetSyncRun
    {
        $lock = Cache::lock(self::LOCK_NAME, self::LOCK_SECONDS);
        if (! $lock->get()) {
            throw new FleetSyncInProgressException;
        }

        try {
            $run = $this->fleet->createRun([
                'trigger' => $trigger,
                'triggered_by' => $user?->id,
                'status' => FleetSyncStatus::Running,
                'started_at' => now(),
            ]);

            try {
                // Los conductores primero: los vehículos apuntan a ellos.
                $drivers = $this->provider->drivers();
                $vehicles = $this->provider->vehicles();
            } catch (FleetProviderUnavailableException $e) {
                return $this->finish($run, FleetSyncStatus::Failed, error: $e->getMessage());
            }

            $missing = $this->missingList($drivers, $vehicles);
            if ($missing !== null) {
                return $this->finish(
                    $run,
                    FleetSyncStatus::Failed,
                    error: "El proveedor de la flota respondió sin {$missing}; no se cambió nada, para no desactivarlos a todos.",
                );
            }

            try {
                $this->skipped = [];
                $summary = DB::transaction(fn (): array => [
                    'drivers' => $this->syncDrivers($drivers),
                    'vehicles' => $this->syncVehicles($vehicles),
                ]);
            } catch (Throwable $e) {
                report($e);

                return $this->finish(
                    $run,
                    FleetSyncStatus::Failed,
                    error: 'No se pudieron guardar los datos de la flota; no se cambió nada. El detalle quedó en el registro del servidor.',
                );
            }

            return $this->finish($run, FleetSyncStatus::Succeeded, $summary, $this->skipped);
        } finally {
            $lock->release();
        }
    }

    /**
     * Qué lista llegó sin ningún registro identificable habiendo copias
     * activas: es una falla del proveedor, no una flota que desapareció.
     * null si no falta ninguna.
     *
     * @param  list<FleetDriverData>  $drivers
     * @param  list<FleetVehicleData>  $vehicles
     */
    private function missingList(array $drivers, array $vehicles): ?string
    {
        $isEmpty = fn (array $records): bool => ! array_any(
            $records,
            fn (FleetDriverData|FleetVehicleData $record): bool => $record->externalId !== null,
        );

        return match (true) {
            $isEmpty($vehicles) && $this->fleet->vehiclesByExternalId()->contains('is_active', true) => 'vehículos',
            $isEmpty($drivers) && $this->fleet->driversByExternalId()->contains('is_active', true) => 'conductores',
            default => null,
        };
    }

    /**
     * @param  list<FleetDriverData>  $records
     * @return array<string, int>
     */
    private function syncDrivers(array $records): array
    {
        $counts = self::EMPTY_COUNTS;
        $existing = $this->fleet->driversByExternalId();
        $seen = [];
        $now = now();

        foreach ($records as $record) {
            $problems = $record->problems();
            $this->checkExternalId($record->externalId, $seen, $problems);
            if ($problems !== []) {
                $this->skip('driver', $record->externalId, $problems, $counts);

                continue;
            }

            $externalId = (string) $record->externalId;
            $seen[$externalId] = true;
            $data = [
                'name' => mb_substr((string) $record->name, 0, 150),
                'license_number' => $record->licenseNumber === null ? null : mb_substr($record->licenseNumber, 0, 50),
            ];

            $this->upsert($existing->get($externalId), new Driver, $externalId, $data, $record->contentHash(), $record->active, $now, $counts);
        }

        $this->deactivateMissing($existing, $seen, $counts);

        return $counts;
    }

    /**
     * @param  list<FleetVehicleData>  $records
     * @return array<string, int>
     */
    private function syncVehicles(array $records): array
    {
        $counts = self::EMPTY_COUNTS;
        $existing = $this->fleet->vehiclesByExternalId();
        $driverIds = $this->fleet->driverIdsByExternalId();
        $seen = [];
        $now = now();

        foreach ($records as $record) {
            $problems = $record->problems();
            $plate = PlateNormalizer::normalize((string) $record->plate);
            if ($record->plate !== null && ($plate === '' || mb_strlen($plate) > self::PLATE_MAX)) {
                $problems[] = "La placa «{$record->plate}» no es válida.";
            }
            $this->checkExternalId($record->externalId, $seen, $problems);
            if ($problems !== []) {
                $this->skip('vehicle', $record->externalId, $problems, $counts);

                continue;
            }

            $externalId = (string) $record->externalId;
            $seen[$externalId] = true;
            $data = [
                'plate' => $plate,
                'brand' => $record->brand === null ? null : mb_substr($record->brand, 0, 50),
                'model' => $record->model === null ? null : mb_substr($record->model, 0, 50),
                'year' => $record->year !== null && $record->year >= 1900 && $record->year <= 2100 ? $record->year : null,
                'fuel_type' => $record->fuelType(),
                'provider_tank_capacity' => $record->tankCapacity !== null && bccomp($record->tankCapacity, '9999999.999', 3) <= 0 ? $record->tankCapacity : null,
                'odometer' => $record->odometer !== null && $record->odometer <= 4_294_967_295 ? $record->odometer : null,
                'driver_external_id' => $record->driverExternalId === null ? null : mb_substr($record->driverExternalId, 0, self::EXTERNAL_ID_MAX),
            ];
            // Enlace que resuelve el ERP: se revisa siempre, porque el conductor
            // puede llegar después que el vehículo, o cambiar en la API.
            $links = [
                'driver_id' => $record->driverExternalId === null ? null : ($driverIds[$record->driverExternalId] ?? null),
            ];

            $this->upsert($existing->get($externalId), new FleetVehicle, $externalId, $data, $record->contentHash(), $record->active, $now, $counts, $links);
        }

        $this->deactivateMissing($existing, $seen, $counts);

        return $counts;
    }

    /**
     * Crea el registro o aplica los cambios, y cuenta qué pasó con él.
     *
     * @param  array<string, mixed>  $data  Datos del proveedor.
     * @param  array<string, mixed>  $links  Enlaces que resuelve el ERP.
     * @param  array<string, int>  $counts
     */
    private function upsert(Driver|FleetVehicle|null $current, Driver|FleetVehicle $new, string $externalId, array $data, string $hash, bool $active, Carbon $now, array &$counts, array $links = []): void
    {
        $outcome = null;

        if ($current === null) {
            $current = $new;
            $current->forceFill(['external_id' => $externalId]);
            $outcome = 'created';
        } else {
            $changed = $current->content_hash !== $hash;
            $outcome = match (true) {
                ! $current->is_active && $active => 'reactivated',
                $current->is_active && ! $active => 'deactivated',
                $changed => 'updated',
                default => null,
            };
        }

        if ($outcome !== null) {
            $current->forceFill([...$data, 'content_hash' => $hash, 'synced_at' => $now, 'is_active' => $active]);
        }
        $current->forceFill($links);

        if ($current->isDirty()) {
            $current->save();
            $counts[$outcome ?? 'updated']++;
        }
    }

    /**
     * Desactiva los registros activos que el proveedor ya no manda.
     *
     * @param  iterable<string, Driver|FleetVehicle>  $existing
     * @param  array<string, true>  $seen
     * @param  array<string, int>  $counts
     */
    private function deactivateMissing(iterable $existing, array $seen, array &$counts): void
    {
        foreach ($existing as $externalId => $model) {
            if ($model->is_active && ! isset($seen[$externalId])) {
                $model->forceFill(['is_active' => false])->save();
                $counts['deactivated']++;
            }
        }
    }

    /**
     * Un identificador demasiado largo o repetido en la misma respuesta no se
     * puede usar. Un registro omitido por otro motivo marca su identificador
     * como visto, para que su copia no se desactive por un dato incompleto.
     *
     * @param  array<string, true>  $seen
     * @param  list<string>  $problems
     */
    private function checkExternalId(?string $externalId, array &$seen, array &$problems): void
    {
        if ($externalId === null) {
            return;
        }
        if (mb_strlen($externalId) > self::EXTERNAL_ID_MAX) {
            $problems[] = 'El identificador externo tiene más de '.self::EXTERNAL_ID_MAX.' caracteres.';

            return;
        }
        if (isset($seen[$externalId])) {
            $problems[] = "El identificador {$externalId} viene repetido; se usó el primero.";

            return;
        }
        if ($problems !== []) {
            $seen[$externalId] = true;
        }
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, int>  $counts
     */
    private function skip(string $type, ?string $externalId, array $problems, array &$counts): void
    {
        $this->skipped[] = ['type' => $type, 'external_id' => $externalId, 'problems' => $problems];
        $counts['skipped']++;
    }

    /**
     * @param  array<string, array<string, int>>|null  $summary
     * @param  list<array{type: string, external_id: ?string, problems: list<string>}>  $skipped
     */
    private function finish(FleetSyncRun $run, FleetSyncStatus $status, ?array $summary = null, array $skipped = [], ?string $error = null): FleetSyncRun
    {
        $run->update([
            'status' => $status,
            'finished_at' => now(),
            'summary' => $summary,
            'skipped' => $skipped === [] ? null : $skipped,
            'error' => $error,
        ]);

        return $run->refresh();
    }
}
