<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Enums\ConsumptionGroup;
use Illuminate\Validation\Rule;

/** Reporte de consumo: además, group_by dice si va por vehículo (por defecto) o por conductor. */
class FuelConsumptionRequest extends FuelReportRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'group_by' => ['sometimes', Rule::enum(ConsumptionGroup::class)]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'group_by' => 'agrupar por'];
    }

    public function group(): ConsumptionGroup
    {
        return ConsumptionGroup::from($this->validated('group_by', ConsumptionGroup::Vehicle->value));
    }
}
