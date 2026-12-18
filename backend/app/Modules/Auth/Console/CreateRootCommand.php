<?php

namespace App\Modules\Auth\Console;

use App\Modules\Auth\Exceptions\RootAlreadyExistsException;
use App\Modules\Auth\Services\UserService;

/**
 * Crea la única cuenta root. Solo existe esta vía: ni la interfaz ni la API
 * pueden crearla o asignarla.
 */
class CreateRootCommand extends CreateUserCommand
{
    protected $signature = 'users:create-root';

    protected $description = 'Crea la única cuenta root, que puede todo y simula otros roles';

    public function handle(UserService $users): int
    {
        $data = $this->askUserData();
        if ($data === null) {
            return self::FAILURE;
        }

        try {
            $root = $users->createRoot($data['name'], $data['email'], $data['password']);
        } catch (RootAlreadyExistsException $e) {
            $this->error($e->getMessage().' Para cambiar su contraseña usa users:root-password.');

            return self::FAILURE;
        }

        $this->info("Cuenta root creada: {$root->name} <{$root->email}>.");

        return self::SUCCESS;
    }
}
