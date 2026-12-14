<?php

namespace App\Modules\Settings\Http\Requests;

use App\Modules\Settings\Support\TaxIdNormalizer;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Support\Str;

/**
 * Reemplazo completo de los datos del taller. NIT, NRC y correo se validan ya
 * normalizados, igual que se guardan.
 */
class UpdateWorkshopSettingsRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['nit', 'nrc'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => TaxIdNormalizer::normalize($this->input($field))]);
            }
        }

        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'trade_name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'nit' => ['nullable', 'string', 'regex:/^(\d{9}|\d{14})$/'],
            'nrc' => ['nullable', 'string', 'regex:/^\d{2,8}$/'],
            'economic_activity' => ['nullable', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9]+$/'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:150'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'trade_name' => 'nombre comercial',
            'legal_name' => 'razón social',
            'nit' => 'NIT',
            'nrc' => 'NRC',
            'economic_activity' => 'giro',
            'address' => 'dirección',
            'phone' => 'teléfono',
            'email' => 'correo electrónico',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'nit.regex' => 'El NIT debe tener 14 dígitos, o 9 si es un DUI.',
            'nrc.regex' => 'El NRC debe tener de 2 a 8 dígitos.',
            'phone.regex' => 'El teléfono solo puede contener dígitos y un signo + al inicio.',
        ];
    }
}
