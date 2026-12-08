<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Shared\Http\Requests\PaginatedRequest;

class ListVehiclesRequest extends PaginatedRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'client_id' => ['sometimes', 'integer', 'exists:clients,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'client_id' => 'cliente',
        ];
    }

    public function clientId(): ?int
    {
        $clientId = $this->validated('client_id');

        return $clientId === null ? null : (int) $clientId;
    }
}
