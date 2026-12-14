<?php

namespace App\Modules\WorkOrders\Http\Requests;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use App\Shared\Http\Requests\PaginatedRequest;
use Illuminate\Validation\Rule;

class ListWorkOrdersRequest extends PaginatedRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', Rule::enum(WorkOrderStatus::class)],
            'vehicle_id' => ['sometimes', 'integer', 'exists:vehicles,id'],
            'overdue' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'status' => 'estado',
            'vehicle_id' => 'vehículo',
            'overdue' => 'atrasadas',
        ];
    }

    public function status(): ?WorkOrderStatus
    {
        $status = $this->validated('status');

        return $status === null ? null : WorkOrderStatus::from($status);
    }

    public function vehicleId(): ?int
    {
        $vehicleId = $this->validated('vehicle_id');

        return $vehicleId === null ? null : (int) $vehicleId;
    }

    /** Solo las atrasadas: con fecha prometida vencida y sin entregar ni cancelar. */
    public function overdue(): bool
    {
        return $this->boolean('overdue');
    }
}
