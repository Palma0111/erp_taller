<?php

namespace App\Modules\Fuel\Repositories;

use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Shared\Support\PlateNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Acceso a datos de la flota, los conductores y la bitácora de
 * sincronizaciones. No contiene reglas de negocio.
 */
class FleetRepository
{
    /**
     * Por placa. Busca en placa (normalizada), marca, modelo, identificador
     * externo y nombre del conductor asignado, si sigue activo: uno que ya no
     * está en la flota no encuentra vehículos. Sin includeInactive, solo activos.
     *
     * @return LengthAwarePaginator<int, FleetVehicle>
     */
    public function paginateVehicles(int $perPage, ?string $search = null, bool $includeInactive = false, ?FuelType $fuelType = null): LengthAwarePaginator
    {
        return FleetVehicle::query()
            ->with('driver')
            ->when($search !== null, function (Builder $query) use ($search): void {
                $term = $this->like((string) $search);
                $plate = PlateNormalizer::normalize((string) $search);
                $query->where(function (Builder $query) use ($term, $plate): void {
                    $query->where('brand', 'like', $term)
                        ->orWhere('model', 'like', $term)
                        ->orWhere('external_id', 'like', $term)
                        ->orWhereHas('driver', fn (Builder $query) => $query->where('is_active', true)->where('name', 'like', $term));
                    if ($plate !== '') {
                        $query->orWhere('plate', 'like', $this->like($plate));
                    }
                });
            })
            ->when($fuelType !== null, fn (Builder $query) => $query->where('fuel_type', $fuelType))
            ->when(! $includeInactive, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('plate')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Por nombre. Busca en nombre, licencia e identificador externo. Sin
     * includeInactive, solo activos.
     *
     * @return LengthAwarePaginator<int, Driver>
     */
    public function paginateDrivers(int $perPage, ?string $search = null, bool $includeInactive = false): LengthAwarePaginator
    {
        return Driver::query()
            ->when($search !== null, function (Builder $query) use ($search): void {
                $term = $this->like((string) $search);
                $query->where(fn (Builder $query) => $query->where('name', 'like', $term)
                    ->orWhere('license_number', 'like', $term)
                    ->orWhere('external_id', 'like', $term));
            })
            ->when(! $includeInactive, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    /**
     * Por placa exacta, ya normalizada. La placa no es única (es dato del
     * proveedor): gana el activo y, entre iguales, el más antiguo.
     */
    public function findVehicleByPlate(string $plate): ?FleetVehicle
    {
        return FleetVehicle::query()
            ->with('driver')
            ->where('plate', $plate)
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();
    }

    public function findVehicle(int $id): ?FleetVehicle
    {
        return FleetVehicle::query()->with('driver')->find($id);
    }

    /**
     * Lee el vehículo y bloquea su fila hasta que termine la transacción, para
     * que dos órdenes abiertas a la vez no se salten la regla de una sola.
     */
    public function findVehicleForUpdate(int $id): ?FleetVehicle
    {
        return FleetVehicle::query()->lockForUpdate()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateVehicle(FleetVehicle $vehicle, array $attributes): FleetVehicle
    {
        $vehicle->update($attributes);

        return $vehicle;
    }

    /**
     * @return Collection<string, Driver>
     */
    public function driversByExternalId(): Collection
    {
        return Driver::query()->get()->keyBy('external_id');
    }

    /**
     * @return Collection<string, FleetVehicle>
     */
    public function vehiclesByExternalId(): Collection
    {
        return FleetVehicle::query()->get()->keyBy('external_id');
    }

    /**
     * Id de cada conductor por su identificador externo.
     *
     * @return array<string, int>
     */
    public function driverIdsByExternalId(): array
    {
        return Driver::query()->pluck('id', 'external_id')->all();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function createRun(array $attributes): FleetSyncRun
    {
        return FleetSyncRun::query()->create($attributes);
    }

    /**
     * De la más reciente a la más antigua, con quién la pidió.
     *
     * @return LengthAwarePaginator<int, FleetSyncRun>
     */
    public function paginateRuns(int $perPage): LengthAwarePaginator
    {
        return FleetSyncRun::query()
            ->with('triggeredBy')
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /** La más reciente que ya terminó, bien o mal. */
    public function latestFinishedRun(): ?FleetSyncRun
    {
        return FleetSyncRun::query()
            ->where('status', '!=', FleetSyncStatus::Running)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->first();
    }

    private function like(string $search): string
    {
        return '%'.addcslashes($search, '\\%_').'%';
    }
}
