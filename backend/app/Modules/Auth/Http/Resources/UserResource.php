<?php

namespace App\Modules\Auth\Http\Resources;

use App\Models\User;
use App\Modules\Auth\Enums\Permission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Usuario de la sesión. Nunca expone la contraseña ni tokens.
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
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role->value,
            'role_label' => $this->role->label(),
            // Lo que puede hacer, para que el frontend no repita la matriz.
            'permissions' => array_map(fn (Permission $permission): string => $permission->value, $this->role->permissions()),
        ];
    }
}
