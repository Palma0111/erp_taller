<?php

namespace App\Modules\Vehicles\Services;

use App\Modules\Vehicles\Exceptions\VehicleHasWorkOrdersException;
use App\Modules\Vehicles\Exceptions\VehicleNotFoundException;
use App\Modules\Vehicles\Exceptions\VehiclePlateTakenException;
use App\Modules\Vehicles\Exceptions\VehicleVinTakenException;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Repositories\VehicleRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Reglas de negocio de vehículos. Recibe datos ya validados, nunca el Request.
 */
class VehicleService
{
    public function __construct(private readonly VehicleRepository $vehicles) {}

    /**
     * @return LengthAwarePaginator<int, Vehicle>
     */
    public function list(int $perPage, ?int $clientId = null): LengthAwarePaginator
    {
        return $this->vehicles->paginate($perPage, $clientId);
    }

    /**
     * @throws VehicleNotFoundException
     */
    public function get(int $id): Vehicle
    {
        return $this->vehicles->find($id) ?? throw new VehicleNotFoundException;
    }

    /**
     * @throws VehicleNotFoundException
     */
    public function findByPlate(string $plate): Vehicle
    {
        return $this->vehicles->findByPlate($plate) ?? throw new VehicleNotFoundException;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws VehiclePlateTakenException
     * @throws VehicleVinTakenException
     */
    public function create(array $data): Vehicle
    {
        $this->ensureIdentifiersAreFree($data);

        return $this->vehicles->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws VehicleNotFoundException
     * @throws VehiclePlateTakenException
     * @throws VehicleVinTakenException
     */
    public function update(int $id, array $data): Vehicle
    {
        $vehicle = $this->get($id);
        $this->ensureIdentifiersAreFree($data, $vehicle->id);

        return $this->vehicles->update($vehicle, $data);
    }

    /**
     * Un vehículo con órdenes de trabajo no se borra: es su historial. La llave
     * foránea de work_orders lo impide también.
     *
     * @throws VehicleNotFoundException
     * @throws VehicleHasWorkOrdersException
     */
    public function delete(int $id): void
    {
        $vehicle = $this->get($id);

        if ($this->vehicles->hasWorkOrders($vehicle)) {
            throw new VehicleHasWorkOrdersException($id);
        }

        $this->vehicles->delete($vehicle);
    }

    /**
     * La placa y el VIN identifican al vehículo: no pueden repetirse.
     * La restricción UNIQUE de la base lo garantiza también.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws VehiclePlateTakenException
     * @throws VehicleVinTakenException
     */
    private function ensureIdentifiersAreFree(array $data, ?int $exceptId = null): void
    {
        if ($this->vehicles->plateExists($data['plate'], $exceptId)) {
            throw new VehiclePlateTakenException($data['plate']);
        }

        if (($data['vin'] ?? null) !== null && $this->vehicles->vinExists($data['vin'], $exceptId)) {
            throw new VehicleVinTakenException($data['vin']);
        }
    }
}
