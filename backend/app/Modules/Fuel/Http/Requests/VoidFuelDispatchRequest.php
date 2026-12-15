<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Shared\Http\Requests\ApiFormRequest;

/** Anular un despacho: el motivo es obligatorio. */
class VoidFuelDispatchRequest extends ApiFormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'motivo'];
    }

    public function reason(): string
    {
        return (string) $this->validated('reason');
    }
}
