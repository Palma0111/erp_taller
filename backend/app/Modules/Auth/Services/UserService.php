<?php

namespace App\Modules\Auth\Services;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Repositories\UserRepository;
use Illuminate\Support\Str;

/**
 * Alta de usuarios del sistema. Recibe datos ya validados.
 */
class UserService
{
    public function __construct(private readonly UserRepository $users) {}

    public function create(string $name, string $email, string $password, Role $role): User
    {
        return $this->users->create([
            'name' => trim($name),
            'email' => Str::lower(trim($email)),
            'password' => $password,
            'role' => $role,
            'is_active' => true,
        ]);
    }
}
