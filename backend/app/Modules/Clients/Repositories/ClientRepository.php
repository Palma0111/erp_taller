<?php

namespace App\Modules\Clients\Repositories;

use App\Modules\Clients\Models\Client;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Acceso a datos de clientes. No contiene reglas de negocio.
 */
class ClientRepository
{
    /**
     * @return LengthAwarePaginator<int, Client>
     */
    public function paginate(int $perPage): LengthAwarePaginator
    {
        return Client::query()
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function find(int $id): ?Client
    {
        return Client::query()->find($id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): Client
    {
        return Client::query()->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Client $client, array $attributes): Client
    {
        $client->update($attributes);

        return $client;
    }

    public function delete(Client $client): void
    {
        $client->delete();
    }

    public function hasVehicles(Client $client): bool
    {
        return $client->vehicles()->exists();
    }
}
