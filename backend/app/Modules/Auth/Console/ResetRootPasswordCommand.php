<?php

namespace App\Modules\Auth\Console;

use App\Modules\Auth\Services\UserService;
use App\Modules\Auth\Support\PasswordRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Contraseña nueva para root, por si se pierde. Cierra sus sesiones. */
class ResetRootPasswordCommand extends Command
{
    protected $signature = 'users:root-password';

    protected $description = 'Asigna una contraseña nueva a la cuenta root';

    public function handle(UserService $users): int
    {
        $data = [
            'password' => (string) $this->secret('Contraseña nueva (mínimo '.PasswordRules::MIN_LENGTH.' caracteres)'),
            'password_confirmation' => (string) $this->secret('Repite la contraseña'),
        ];

        $validator = Validator::make($data, ['password' => PasswordRules::rules()], [
            'required' => 'La contraseña es obligatoria.',
            'min' => 'La contraseña debe tener al menos :min caracteres.',
            'max' => 'La contraseña no puede tener más de :max caracteres.',
            'confirmed' => 'Las contraseñas no coinciden.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $root = $users->resetRootPassword($data['password']);
        if ($root === null) {
            $this->error('Todavía no hay cuenta root. Créala con users:create-root.');

            return self::FAILURE;
        }

        $this->info("Contraseña cambiada para {$root->email}. Se cerraron sus sesiones.");

        return self::SUCCESS;
    }
}
