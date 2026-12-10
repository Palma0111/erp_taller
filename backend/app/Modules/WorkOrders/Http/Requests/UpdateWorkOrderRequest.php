<?php

namespace App\Modules\WorkOrders\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;

/**
 * PUT reemplaza los campos editables de la orden: lo opcional que no se
 * envía queda vacío (null). El estado, el vehículo y el kilometraje no se
 * editan aquí.
 */
class UpdateWorkOrderRequest extends ApiFormRequest
{
    private const OPTIONAL_FIELDS = ['diagnosis', 'notes', 'promised_at'];

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $max = 'max:'.StoreWorkOrderRequest::TEXT_MAX_LENGTH;

        return [
            'reported_issue' => ['required', 'string', $max],
            'diagnosis' => ['nullable', 'string', $max],
            'notes' => ['nullable', 'string', $max],
            // Puede quedar en el pasado: así se corrigen órdenes viejas.
            'promised_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reported_issue' => 'falla reportada',
            'diagnosis' => 'diagnóstico',
            'notes' => 'notas',
            'promised_at' => 'fecha prometida',
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (self::OPTIONAL_FIELDS as $field) {
            if (! $this->has($field)) {
                $this->merge([$field => null]);
            }
        }
    }
}
