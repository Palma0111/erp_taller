<?php

namespace App\Modules\Auth\Console;

use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Services\UserService;
use App\Modules\Auth\Support\PasswordRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Crea un usuario desde la terminal. La contraseña se escribe oculta y nunca
 * pasa por argumentos, para que no quede en el historial de la terminal.
 *
 * El rol va en --role; sin él se crea un administrador, que es el uso de
 * siempre: crear el primer usuario.
 */
class CreateUserCommand extends Command
{
    public const PASSWORD_MIN_LENGTH = PasswordRules::MIN_LENGTH;

    protected $signature = 'users:create
        {--role=admin : Rol del usuario: admin, reception, mechanic, inventory_manager o fuel_dispatcher}';

    protected $description = 'Crea un usuario que puede iniciar sesión en el ERP';

    public function handle(UserService $users): int
    {
        $role = (string) $this->option('role');
        if (Role::tryFrom($role) === null) {
            $this->error('El rol no es válido. Usa uno de estos: '.implode(', ', Role::values()).'.');

            return self::FAILURE;
        }

        $data = $this->askUserData();
        if ($data === null) {
            return self::FAILURE;
        }

        $user = $users->create($data['name'], $data['email'], $data['password'], Role::from($role));

        $this->info("Usuario creado: {$user->name} <{$user->email}>.");
        $this->line("Rol: {$user->role->label()}.");

        return self::SUCCESS;
    }

    /**
     * Pide y valida los datos del usuario; null si no son válidos (ya se
     * mostraron los errores).
     *
     * @return array{name: string, email: string, password: string, password_confirmation: string}|null
     */
    protected function askUserData(): ?array
    {
        $data = [
            'name' => (string) $this->ask('Nombre'),
            'email' => Str::lower(trim((string) $this->ask('Correo electrónico'))),
            'password' => (string) $this->secret('Contraseña (mínimo '.self::PASSWORD_MIN_LENGTH.' caracteres)'),
            'password_confirmation' => (string) $this->secret('Repite la contraseña'),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:150', 'unique:users,email'],
            'password' => PasswordRules::rules(),
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'min' => 'La contraseña debe tener al menos :min caracteres.',
            'email' => 'El correo electrónico no es válido.',
            'unique' => 'Ya existe un usuario con ese correo electrónico.',
            'confirmed' => 'Las contraseñas no coinciden.',
        ], [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'password' => 'contraseña',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return null;
        }

        return $data;
    }
}
