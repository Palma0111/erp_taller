<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Support\PasswordRules;

/**
 * Alta de un usuario: nace activo, con la contraseña que le da el
 * administrador.
 */
class StoreUserRequest extends UpdateUserRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['is_active']);

        return [...$rules, 'password' => PasswordRules::rules()];
    }
}
