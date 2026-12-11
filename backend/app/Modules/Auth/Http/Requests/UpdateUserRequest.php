<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Enums\Role;
use App\Modules\Auth\Services\UserService;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * Reemplazo completo de un usuario: nombre, correo, rol y estado. La
 * contraseña tiene su propia ruta.
 */
class UpdateUserRequest extends ApiFormRequest
{
    public const NAME_MAX_LENGTH = 150;

    public const EMAIL_MAX_LENGTH = 150;

    /** El correo se valida ya normalizado, igual que se guarda. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => UserService::normalizeEmail($this->input('email'))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.self::NAME_MAX_LENGTH],
            'email' => ['required', 'string', 'email:rfc', 'max:'.self::EMAIL_MAX_LENGTH],
            'role' => ['required', Rule::enum(Role::class)],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'role' => 'rol',
            'is_active' => 'activo',
            'password' => 'contraseña',
        ];
    }
}
