<?php

namespace App\Modules\Clients\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;

class StoreClientRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            // Solo dígitos, con un + opcional al inicio.
            'phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9]+$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'phone' => 'teléfono',
            'email' => 'correo electrónico',
            'address' => 'dirección',
            'notes' => 'notas',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'phone.regex' => 'El teléfono solo puede contener dígitos y un signo + al inicio.',
        ];
    }
}
