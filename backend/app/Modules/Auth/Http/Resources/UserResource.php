<?php

namespace App\Modules\Auth\Http\Resources;

use App\Models\User;
use App\Modules\Auth\Enums\Permission;
use App\Modules\Auth\Enums\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Usuario de la sesión. Nunca expone la contraseña ni tokens. Mientras simula
 * un rol, role, role_label y permissions son los del rol simulado.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $role = $this->effectiveRole();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $role->value,
            'role_label' => $this->isSimulatingRole() ? $role->label() : $this->roleLabel(),
            // Lo que puede hacer, para que el frontend no repita la matriz.
            'permissions' => array_map(fn (Permission $permission): string => $permission->value, $role->permissions()),
            // Solo para root, también durante la simulación.
            'simulation' => $this->when((bool) $this->is_root, fn (): array => [
                'active' => $this->isSimulatingRole(),
                'own_role_label' => $this->roleLabel(),
                'roles' => array_map(fn (Role $role): array => [
                    'value' => $role->value,
                    'label' => $role->label(),
                ], Role::cases()),
            ]),
        ];
    }
}
