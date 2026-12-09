<?php

namespace App\Modules\WorkOrders\Http\Requests;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Shared\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * El servicio decide si el salto es válido; aquí solo se valida que el
 * estado exista.
 */
class ChangeWorkOrderStatusRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(WorkOrderStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['status' => 'estado'];
    }

    public function status(): WorkOrderStatus
    {
        return WorkOrderStatus::from($this->validated('status'));
    }
}
