<?php

namespace App\Modules\Vehicles\Repositories;

use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Support\PlateNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Acceso a datos de vehículos. No contiene reglas de negocio.
 */
class VehicleRepository
{
    /**
     * @return LengthAwarePaginator<int, Vehicle>
     */
    public function paginate(int $perPage, ?int $clientId = null): LengthAwarePaginator
    {
        return Vehicle::query()
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId))
            ->orderBy('plate')
            ->paginate($perPage);
    }

    public function find(int $id): ?Vehicle
    {
        return Vehicle::query()->with('client')->find($id);
    }

    /**
     * Busca por placa aplicando la misma normalización con la que se guarda.
     */
    public function findByPlate(string $plate): ?Vehicle
    {
        return Vehicle::query()
            ->with('client')
            ->where('plate', PlateNormalizer::normalize($plate))
            ->first();
    }

    public function plateExists(string $plate, ?int $exceptId = null): bool
    {
        return Vehicle::query()
            ->where('plate', PlateNormalizer::normalize($plate))
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function vinExists(string $vin, ?int $exceptId = null): bool
    {
        return Vehicle::query()
            ->where('vin', mb_strtoupper(trim($vin)))
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Vehicle
    {
        return Vehicle::query()->create($attributes)->load('client');
    }

    /**
     * Lee el vehículo y bloquea su fila hasta que termine la transacción.
     * Debe llamarse dentro de DB::transaction.
     */
    public function findForUpdate(int $id): ?Vehicle
    {
        return Vehicle::query()->lockForUpdate()->find($id);
    }

    public function updateMileage(Vehicle $vehicle, int $mileage): void
    {
        $vehicle->update(['mileage' => $mileage]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Vehicle $vehicle, array $attributes): Vehicle
    {
        $vehicle->update($attributes);

        return $vehicle->load('client');
    }

    public function delete(Vehicle $vehicle): void
    {
        $vehicle->delete();
    }

    public function hasWorkOrders(Vehicle $vehicle): bool
    {
        return $vehicle->workOrders()->exists();
    }
}
