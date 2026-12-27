<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Modules\Auth\Enums\Permission;
use App\Modules\Auth\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property Role $role
 * @property bool $is_active
 * @property bool|null $is_root Única cuenta root; null en las demás. No es asignable en masa.
 */
#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * Rol que se simula en esta petición (middleware ApplySimulatedRole). No es
     * un atributo: nunca se guarda en la base.
     */
    private ?Role $simulatedRole = null;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'is_root' => 'boolean',
        ];
    }

    public function hasPermission(Permission $permission): bool
    {
        return $this->effectiveRole()->can($permission);
    }

    /** Nombre de su rol real para mostrar; el de root no es un rol. */
    public function roleLabel(): string
    {
        return $this->is_root ? 'Root' : $this->role->label();
    }

    /** Rol con el que se revisan los permisos: el simulado o, si no hay, el real. */
    public function effectiveRole(): Role
    {
        return $this->simulatedRole ?? $this->role;
    }

    public function simulateRole(?Role $role): void
    {
        $this->simulatedRole = $role;
    }

    public function isSimulatingRole(): bool
    {
        return $this->simulatedRole !== null;
    }
}
