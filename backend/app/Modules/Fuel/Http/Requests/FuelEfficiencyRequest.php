<?php

namespace App\Modules\Fuel\Http\Requests;

/** Reporte de rendimiento: además, out_of_range=1 deja solo los vehículos fuera de su rango. */
class FuelEfficiencyRequest extends FuelReportRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'out_of_range' => ['sometimes', 'boolean']];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'out_of_range' => 'solo fuera de rango'];
    }

    public function onlyOutOfRange(): bool
    {
        return $this->boolean('out_of_range');
    }
}
