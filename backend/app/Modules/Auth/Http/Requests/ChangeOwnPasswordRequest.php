<?php

namespace App\Modules\Auth\Http\Requests;

use App\Modules\Auth\Support\PasswordRules;
use App\Shared\Http\Requests\ApiFormRequest;

/** Mi cuenta: la contraseña actual y la nueva, distinta y confirmada. */
class ChangeOwnPasswordRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...PasswordRules::rules(), 'different:current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'current_password' => 'contraseña actual',
            'password' => 'contraseña nueva',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'password.different' => 'La contraseña nueva debe ser distinta de la actual.',
        ];
    }

    public function password(): string
    {
        return (string) $this->validated('password');
    }
}
