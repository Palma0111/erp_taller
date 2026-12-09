<?php

namespace App\Modules\Clients\Repositories;

use App\Modules\Clients\Models\Client;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Acceso a datos de clientes. No contiene reglas de negocio.
 */
class ClientRepository
{
    /**
     * Si hay término, filtra por nombre (sin distinguir mayúsculas ni tildes,
     * por la intercalación utf8mb4_unicode_ci) o, cuando el término parece un
     * teléfono, por sus dígitos sin importar el formato.
     *
     * @return LengthAwarePaginator<int, Client>
     */
    public function paginate(int $perPage, ?string $search = null): LengthAwarePaginator
    {
        return Client::query()
            ->when($search !== null, fn (Builder $query) => $this->applySearch($query, (string) $search))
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

    public function hasWorkOrders(Client $client): bool
    {
        return $client->workOrders()->exists();
    }

    /**
     * @param  Builder<Client>  $query
     */
    private function applySearch(Builder $query, string $search): void
    {
        $query->where(function (Builder $query) use ($search) {
            $query->where('name', 'like', '%'.$this->escapeLike($search).'%');

            // Solo dígitos y separadores de teléfono: "7221-8519", "+503 7990".
            if (preg_match('/^[\d\s+\-().]+$/', $search) === 1) {
                $digits = preg_replace('/\D+/', '', $search) ?? '';
                if ($digits !== '') {
                    $query->orWhere('phone', 'like', '%'.$digits.'%');
                }
            }
        });
    }

    /** Los comodines de LIKE se buscan como texto literal. */
    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
