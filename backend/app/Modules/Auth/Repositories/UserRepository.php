<?php

namespace App\Modules\Auth\Repositories;

use App\Models\User;
use App\Modules\Auth\Enums\Role;

/**
 * Acceso a datos de usuarios. No contiene reglas de negocio.
 */
class UserRepository
{
    /**
     * @param  array{name: string, email: string, password: string, role: Role, is_active: bool}  $attributes
     */
    public function create(array $attributes): User
    {
        // El modelo convierte la contraseña en hash (cast "hashed").
        return User::query()->create($attributes);
    }
}
