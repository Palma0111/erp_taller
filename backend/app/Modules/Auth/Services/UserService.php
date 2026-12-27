<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Exceptions\LastAdminException;
use App\Modules\Auth\Exceptions\OwnAccessLockedException;
use App\Modules\Auth\Exceptions\RootAlreadyExistsException;
use App\Modules\Auth\Exceptions\RootLockedException;
use App\Modules\Auth\Exceptions\UseAccountPasswordException;
use App\Modules\Auth\Exceptions\UserEmailTakenException;
use App\Modules\Auth\Exceptions\UserNotFoundException;
use App\Modules\Auth\Repositories\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Usuarios del sistema. Recibe datos ya validados.
 *
 * Los usuarios no se borran: las órdenes y los movimientos guardan quién los
 * registró. Se desactivan, y eso cierra sus sesiones. Siempre queda al menos
 * un administrador activo, y nadie se quita el acceso a sí mismo.
 *
 * La cuenta root es una sola, se crea desde la terminal y nadie la modifica
 * desde la gestión de usuarios.
 */
class UserService
{
    public function __construct(private readonly UserRepository $users) {}

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function list(int $perPage, ?string $search = null, bool $includeInactive = false): LengthAwarePaginator
    {
        return $this->users->paginate($perPage, $search, $includeInactive);
    }

    /**
     * @throws UserNotFoundException
     */
    public function get(int $id): User
    {
        return $this->users->find($id) ?? throw new UserNotFoundException($id);
    }

    /**
     * @throws UserEmailTakenException
     */
    public function create(string $name, string $email, string $password, Role $role): User
    {
        $email = self::normalizeEmail($email);
        $this->ensureEmailIsFree($email);

        return $this->users->create([
            'name' => trim($name),
            'email' => $email,
            'password' => $password,
            'role' => $role,
            'is_active' => true,
        ]);
    }

    /**
     * Crea la única cuenta root: un administrador que además puede simular
     * otros roles.
     *
     * @throws RootAlreadyExistsException
     * @throws UserEmailTakenException
     */
    public function createRoot(string $name, string $email, string $password): User
    {
        return DB::transaction(function () use ($name, $email, $password): User {
            if ($this->users->findRootForUpdate() !== null) {
                throw new RootAlreadyExistsException;
            }

            return $this->users->markAsRoot($this->create($name, $email, $password, Role::Admin));
        });
    }

    /**
     * Contraseña nueva para root desde la terminal, por si se pierde. Cierra
     * sus sesiones. Devuelve null si todavía no hay root.
     */
    public function resetRootPassword(string $password): ?User
    {
        return DB::transaction(function () use ($password): ?User {
            $root = $this->users->findRootForUpdate();

            if ($root !== null) {
                $this->replacePassword($root, $password);
                $this->users->deleteSessions($root->id);
            }

            return $root;
        });
    }

    /**
     * Reemplaza nombre, correo, rol y estado. Bloquea primero a los
     * administradores activos y después al usuario, para que dos cambios
     * simultáneos no dejen el sistema sin administradores.
     *
     * @param  array{name: string, email: string, role: string, is_active: bool}  $data
     *
     * @throws UserNotFoundException
     * @throws RootLockedException
     * @throws UserEmailTakenException
     * @throws OwnAccessLockedException
     * @throws LastAdminException
     */
    public function update(int $id, array $data, User $actor): User
    {
        return DB::transaction(function () use ($id, $data, $actor): User {
            $adminIds = $this->users->lockActiveAdminIds();
            $user = $this->users->findForUpdate($id) ?? throw new UserNotFoundException($id);
            $this->ensureIsNotRoot($user);

            $email = self::normalizeEmail($data['email']);
            $this->ensureEmailIsFree($email, $user->id);

            $role = Role::from($data['role']);
            $isActive = (bool) $data['is_active'];

            if ($user->is($actor)) {
                if ($role !== $user->role) {
                    throw new OwnAccessLockedException('role');
                }
                if (! $isActive) {
                    throw new OwnAccessLockedException('is_active');
                }
            }

            $wasActiveAdmin = in_array($user->id, $adminIds, true);
            if ($wasActiveAdmin && count($adminIds) === 1 && ($role !== Role::Admin || ! $isActive)) {
                throw new LastAdminException($isActive ? 'role' : 'is_active');
            }

            $deactivated = $user->is_active && ! $isActive;

            $this->users->update($user, [
                'name' => trim($data['name']),
                'email' => $email,
                'role' => $role,
                'is_active' => $isActive,
            ]);

            if ($deactivated) {
                $this->users->deleteSessions($user->id);
            }

            return $user;
        });
    }

    /**
     * El administrador asigna una contraseña nueva a otro usuario. Se cierran
     * todas las sesiones de ese usuario.
     *
     * @throws UserNotFoundException
     * @throws RootLockedException
     * @throws UseAccountPasswordException
     */
    public function setPassword(int $id, string $password, User $actor): User
    {
        if ($id === $actor->id) {
            throw new UseAccountPasswordException;
        }

        return DB::transaction(function () use ($id, $password): User {
            $user = $this->users->findForUpdate($id) ?? throw new UserNotFoundException($id);
            $this->ensureIsNotRoot($user);

            $this->replacePassword($user, $password);
            $this->users->deleteSessions($user->id);

            return $user;
        });
    }

    /**
     * Mi cuenta: la contraseña actual ya se validó. Se cierran las demás
     * sesiones del usuario; la actual sigue abierta.
     */
    public function changeOwnPassword(User $user, string $password, ?string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $password, $currentSessionId): void {
            $this->replacePassword($user, $password);
            $this->users->deleteSessions($user->id, $currentSessionId);
        });
    }

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * @throws RootLockedException
     */
    private function ensureIsNotRoot(User $user): void
    {
        if ($user->is_root) {
            throw new RootLockedException;
        }
    }

    private function replacePassword(User $user, string $password): void
    {
        // Un token "recordarme" anterior deja de servir con la contraseña vieja.
        $user->setRememberToken(Str::random(60));
        $this->users->update($user, ['password' => $password]);
    }

    /**
     * @throws UserEmailTakenException
     */
    private function ensureEmailIsFree(string $email, ?int $exceptId = null): void
    {
        if ($this->users->emailExists($email, $exceptId)) {
            throw new UserEmailTakenException($email);
        }
    }
}
