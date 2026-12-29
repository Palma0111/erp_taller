<?php

namespace App\Modules\Fuel\Services;

use App\Modules\Fuel\Enums\FleetSyncHealth;
use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Exceptions\FleetVehicleNotFoundException;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Repositories\FleetRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Consulta de la flota, los conductores y la bitácora, y los datos propios del
 * ERP de cada vehículo. Los datos del proveedor solo los cambia
 * FleetSyncService.
 */
class FleetService
{
    /** Lo que el ERP puede editar de un vehículo de la flota. */
    private const EDITABLE_FIELDS = ['local_tank_capacity', 'expected_km_per_gallon'];

    public function __construct(private readonly FleetRepository $fleet) {}

    /**
     * @return LengthAwarePaginator<int, FleetVehicle>
     */
    public function listVehicles(int $perPage, ?string $search = null, bool $includeInactive = false, ?FuelType $fuelType = null): LengthAwarePaginator
    {
        return $this->fleet->paginateVehicles($perPage, $search, $includeInactive, $fuelType);
    }

    /**
     * @throws FleetVehicleNotFoundException
     */
    public function getVehicle(int $id): FleetVehicle
    {
        return $this->fleet->findVehicle($id) ?? throw new FleetVehicleNotFoundException($id);
    }

    /**
     * @throws FleetVehicleNotFoundException
     */
    public function findVehicleByPlate(string $plate): FleetVehicle
    {
        return $this->fleet->findVehicleByPlate($plate) ?? throw new FleetVehicleNotFoundException;
    }

    /**
     * Cambia solo los datos propios que vienen en $data.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FleetVehicleNotFoundException
     */
    public function updateVehicle(int $id, array $data): FleetVehicle
    {
        $vehicle = $this->getVehicle($id);

        $this->fleet->updateVehicle($vehicle, array_intersect_key($data, array_flip(self::EDITABLE_FIELDS)));

        return $vehicle->refresh()->load('driver');
    }

    /**
     * @return LengthAwarePaginator<int, Driver>
     */
    public function listDrivers(int $perPage, ?string $search = null, bool $includeInactive = false): LengthAwarePaginator
    {
        return $this->fleet->paginateDrivers($perPage, $search, $includeInactive);
    }

    /**
     * @return LengthAwarePaginator<int, FleetSyncRun>
     */
    public function listSyncRuns(int $perPage): LengthAwarePaginator
    {
        return $this->fleet->paginateRuns($perPage);
    }

    /**
     * Si la flota está al día, según la última sincronización terminada. Una
     * en curso no cuenta: si se quedó colgada, la anterior acaba por vencer.
     *
     * @return array{status: string, last_run_at: ?string}
     */
    public function syncHealth(): array
    {
        $run = $this->fleet->latestFinishedRun();
        $health = match (true) {
            $run === null => FleetSyncHealth::Never,
            $run->status === FleetSyncStatus::Failed => FleetSyncHealth::Failed,
            $run->started_at->lt(now()->subHours((int) config('fleet.stale_after_hours'))) => FleetSyncHealth::Stale,
            default => FleetSyncHealth::Ok,
        };

        return ['status' => $health->value, 'last_run_at' => $run?->started_at->toIso8601String()];
    }
}
