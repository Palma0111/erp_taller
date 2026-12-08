<?php

namespace App\Modules\Clients\Http\Requests;

/**
 * PUT reemplaza el recurso completo: aplica las mismas reglas que la creación
 * y un campo opcional que no se envía queda vacío (null).
 */
class UpdateClientRequest extends StoreClientRequest
{
    private const OPTIONAL_FIELDS = ['email', 'address', 'notes'];

    protected function prepareForValidation(): void
    {
        foreach (self::OPTIONAL_FIELDS as $field) {
            if (! $this->has($field)) {
                $this->merge([$field => null]);
            }
        }
    }
}
