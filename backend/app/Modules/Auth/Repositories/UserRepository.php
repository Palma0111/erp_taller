<?php

namespace App\Modules\Auth\Repositories;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Acceso a datos de usuarios y de sus sesiones. No contiene reglas de negocio.
 */
class UserRepository
{
    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function paginate(int $perPage, ?string $search = null, bool $includeInactive = false): LengthAwarePaginator
    {
        return User::query()
            ->when($search !== null, function (Builder $query) use ($search): void {
                $term = '%'.addcslashes((string) $search, '\\%_').'%';
                $query->where(fn (Builder $query) => $query->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when(! $includeInactive, fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function find(int $id): ?User
    {
        return User::query()->find($id);
    }

    public function findForUpdate(int $id): ?User
    {
        return User::query()->lockForUpdate()->find($id);
    }

    /**
     * Ids de los administradores activos, con sus filas bloqueadas hasta el
     * final de la transacción. Siempre en el mismo orden, para no cruzar
     * bloqueos con otra petición.
     *
     * @return list<int>
     */
    public function lockActiveAdminIds(): array
    {
        return User::query()
            ->where('role', Role::Admin)
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    public function emailExists(string $email, ?int $exceptId = null): bool
    {
        return User::query()
            ->where('email', $email)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    /**
     * @param  array{name: string, email: string, password: string, role: Role, is_active: bool}  $attributes
     */
    public function create(array $attributes): User
    {
        // El modelo convierte la contraseña en hash (cast "hashed").
        return User::query()->create($attributes);
    }

    public function findRootForUpdate(): ?User
    {
        return User::query()->where('is_root', true)->lockForUpdate()->first();
    }

    /** is_root no es asignable en masa: este es el único lugar que lo marca. */
    public function markAsRoot(User $user): User
    {
        $user->forceFill(['is_root' => true])->save();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $user, array $attributes): User
    {
        $user->fill($attributes)->save();

        return $user;
    }

    /**
     * Cierra las sesiones guardadas en la base (SESSION_DRIVER=database),
     * salvo la indicada.
     */
    public function deleteSessions(int $userId, ?string $exceptSessionId = null): void
    {
        DB::table((string) config('session.table', 'sessions'))
            ->where('user_id', $userId)
            ->when($exceptSessionId !== null, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
