<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Support\PasswordRules;
use App\Shared\Http\Requests\ApiFormRequest;

/** Contraseña nueva que el administrador asigna a otro usuario. */
class SetUserPasswordRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['password' => PasswordRules::rules()];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password' => 'contraseña'];
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}
