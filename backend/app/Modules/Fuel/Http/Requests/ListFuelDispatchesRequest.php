<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Shared\Http\Requests\PaginatedRequest;

/**
 * Despachos: paginación y filtros por días del taller (from y to, incluidos),
 * vehículo, conductor, tanque y voided (1 solo anulados, 0 solo vigentes).
 */
class ListFuelDispatchesRequest extends PaginatedRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'fleet_vehicle_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'driver_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'fuel_tank_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'voided' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...parent::attributes(),
            'from' => 'desde',
            'to' => 'hasta',
            'fleet_vehicle_id' => 'vehículo',
            'driver_id' => 'conductor',
            'fuel_tank_id' => 'tanque',
            'voided' => 'anulados',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'date_format' => 'El campo :attribute debe ser una fecha AAAA-MM-DD.',
            'to.after_or_equal' => 'La fecha hasta no puede ser anterior a la fecha desde.',
        ];
    }

    public function from(): ?string
    {
        return $this->validated('from');
    }

    public function to(): ?string
    {
        return $this->validated('to');
    }

    public function fleetVehicleId(): ?int
    {
        return $this->optionalId('fleet_vehicle_id');
    }

    public function driverId(): ?int
    {
        return $this->optionalId('driver_id');
    }

    public function tankId(): ?int
    {
        return $this->optionalId('fuel_tank_id');
    }

    /** true, solo anulados; false, solo vigentes; null, todos. */
    public function voided(): ?bool
    {
        return $this->has('voided') ? $this->boolean('voided') : null;
    }

    private function optionalId(string $field): ?int
    {
        $value = $this->validated($field);

        return $value === null ? null : (int) $value;
    }
}
