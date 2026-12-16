<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Support\ReportPeriod;
use App\Shared\Http\Requests\ApiFormRequest;

/**
 * Período de un reporte (from y to, días del taller, incluidos) y formato:
 * json, por defecto, o csv para descargarlo.
 */
class FuelReportRequest extends ApiFormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'format' => ['sometimes', 'in:json,csv'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['from' => 'desde', 'to' => 'hasta', 'format' => 'formato'];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'date_format' => 'El campo :attribute debe ser una fecha AAAA-MM-DD.',
            'to.after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde.',
            'format.in' => 'El formato debe ser json o csv.',
        ];
    }

    public function period(): ReportPeriod
    {
        return new ReportPeriod($this->validated('from'), $this->validated('to'));
    }

    public function wantsCsv(): bool
    {
        return $this->validated('format') === 'csv';
    }
}
