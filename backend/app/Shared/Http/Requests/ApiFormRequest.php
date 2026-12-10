<?php

namespace App\Shared\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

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
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'email' => 'El campo :attribute debe ser un correo electrónico válido.',
            // Las reglas de tamaño se leen según el tipo del campo.
            'max' => [
                'string' => 'El campo :attribute no puede tener más de :max caracteres.',
                'numeric' => 'El campo :attribute no puede ser mayor que :max.',
            ],
            'min' => [
                'string' => 'El campo :attribute debe tener al menos :min caracteres.',
                'numeric' => 'El campo :attribute no puede ser menor que :min.',
            ],
            'numeric' => 'El campo :attribute debe ser un número.',
            'decimal' => 'El campo :attribute tiene más decimales de los permitidos.',
            'date' => 'El campo :attribute debe ser una fecha válida.',
            'after_or_equal' => 'El campo :attribute no puede ser anterior a :date.',
            // Rule::enum() es una regla objeto: Laravel busca su mensaje por el
            // nombre de la clase, no por "enum".
            Enum::class => 'El valor del campo :attribute no es válido.',
            'enum' => 'El valor del campo :attribute no es válido.',
            'size' => 'El campo :attribute debe tener exactamente :size caracteres.',
            'regex' => 'El formato del campo :attribute no es válido.',
            'exists' => 'El :attribute seleccionado no existe.',
            'boolean' => 'El campo :attribute debe ser verdadero o falso.',
            'required_without' => 'El campo :attribute es obligatorio cuando no se indica :values.',
            'confirmed' => 'La confirmación de :attribute no coincide.',
            'different' => 'El campo :attribute debe ser distinto de :other.',
            'current_password' => 'La contraseña actual no es correcta.',
        ];
    }
}
