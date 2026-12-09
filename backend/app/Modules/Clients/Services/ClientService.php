<?php

namespace App\Modules\Clients\Services;

use App\Modules\Clients\Exceptions\ClientHasVehiclesException;
use App\Modules\Clients\Exceptions\ClientHasWorkOrdersException;
use App\Modules\Clients\Exceptions\ClientNotFoundException;
use App\Modules\Clients\Models\Client;
use App\Modules\Clients\Repositories\ClientRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Reglas de negocio de clientes. Recibe datos ya validados, nunca el Request.
 */
class ClientService
{
    public function __construct(private readonly ClientRepository $clients) {}

    /**
     * @return LengthAwarePaginator<int, Client>
     */
    public function list(int $perPage, ?string $search = null): LengthAwarePaginator
    {
        return $this->clients->paginate($perPage, $search);
    }

    /**
     * @throws ClientNotFoundException
     */
    public function get(int $id): Client
    {
        return $this->clients->find($id) ?? throw new ClientNotFoundException($id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Client
    {
        return $this->clients->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ClientNotFoundException
     */
    public function update(int $id, array $data): Client
    {
        return $this->clients->update($this->get($id), $data);
    }

    /**
     * Un cliente con vehículos u órdenes de trabajo no se puede borrar. Puede
     * tener OT sin vehículos si su vehículo cambió de dueño. Las claves foráneas
     * (restrictOnDelete) lo garantizan también a nivel de base de datos.
     *
     * @throws ClientNotFoundException
     * @throws ClientHasVehiclesException
     * @throws ClientHasWorkOrdersException
     */
    public function delete(int $id): void
    {
        $client = $this->get($id);

        if ($this->clients->hasVehicles($client)) {
            throw new ClientHasVehiclesException($id);
        }

        if ($this->clients->hasWorkOrders($client)) {
            throw new ClientHasWorkOrdersException($id);
        }

        $this->clients->delete($client);
    }
}
