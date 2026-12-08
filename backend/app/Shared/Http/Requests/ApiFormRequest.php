<?php

namespace App\Shared\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base de los Form Requests de la API: mensajes de validación en español.
 *
 * Cada subclase define rules() y attributes() con los nombres de campo
 * en español; los mensajes específicos van en su propio messages().
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'email' => 'El campo :attribute debe ser un correo electrónico válido.',
            'max' => 'El campo :attribute no puede tener más de :max caracteres.',
            'size' => 'El campo :attribute debe tener exactamente :size caracteres.',
            'regex' => 'El formato del campo :attribute no es válido.',
            'exists' => 'El :attribute seleccionado no existe.',
        ];
    }
}
