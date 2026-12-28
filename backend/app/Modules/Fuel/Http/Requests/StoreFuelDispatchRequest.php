<?php

namespace App\Modules\Fuel\Http\Requests;

use App\Modules\Fuel\Support\FuelDecimal;
use App\Shared\Http\Requests\ApiFormRequest;

/**
 * Despacho manual: tanque, vehículo de la flota, conductor, galones (hasta 3
 * decimales) y kilometraje; las lecturas del medidor son opcionales, pero van
 * juntas. odometer_confirmed acepta un kilometraje que sube demasiado. El costo, la fecha y quién despachó los pone el servidor.
 */
class StoreFuelDispatchRequest extends ApiFormRequest
{
    /** Kilometraje: 7 cifras, de sobra para un vehículo. */
    public const MAX_ODOMETER = 9999999;

    /** Lectura del medidor de la bomba: DECIMAL(12,3). */
    public const MAX_METER = '999999999.999';

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'fuel_tank_id' => ['bail', 'required', 'integer', 'exists:fuel_tanks,id'],
            'fleet_vehicle_id' => ['bail', 'required', 'integer', 'exists:fleet_vehicles,id'],
            'driver_id' => ['bail', 'required', 'integer', 'exists:drivers,id'],
            'gallons' => ['bail', 'required', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.StoreFuelTankRequest::MAX_GALLONS],
            'odometer' => ['required', 'integer', 'min:0', 'max:'.self::MAX_ODOMETER],
            'odometer_confirmed' => ['sometimes', 'boolean'],
            'meter_start' => ['nullable', 'required_with:meter_end', 'numeric', 'decimal:0,3', 'min:0', 'max:'.self::MAX_METER],
            'meter_end' => ['nullable', 'required_with:meter_start', 'numeric', 'decimal:0,3', 'gte:meter_start', 'max:'.self::MAX_METER],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'fuel_tank_id' => 'tanque',
            'fleet_vehicle_id' => 'vehículo',
            'driver_id' => 'conductor',
            'gallons' => 'galones',
            'odometer' => 'kilometraje',
            'odometer_confirmed' => 'confirmación del kilometraje',
            'meter_start' => 'lectura inicial del medidor',
            'meter_end' => 'lectura final del medidor',
        ];
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'gallons.gt' => 'Los galones deben ser más que 0.',
            'gallons.decimal' => 'Los galones pueden tener como máximo 3 decimales.',
            'meter_start.decimal' => 'La lectura inicial del medidor puede tener como máximo 3 decimales.',
            'meter_end.decimal' => 'La lectura final del medidor puede tener como máximo 3 decimales.',
            'required_with' => 'Envía las dos lecturas del medidor, o ninguna.',
            'meter_end.gte' => 'La lectura final del medidor no puede ser menor que la inicial.',
        ];
    }

    /**
     * @return array{fuel_tank_id: int, fleet_vehicle_id: int, driver_id: int, gallons: string, odometer: int, odometer_confirmed: bool, meter_start: ?string, meter_end: ?string}
     */
    public function dispatchData(): array
    {
        $meterStart = $this->validated('meter_start');
        $meterEnd = $this->validated('meter_end');

        return [
            'fuel_tank_id' => (int) $this->validated('fuel_tank_id'),
            'fleet_vehicle_id' => (int) $this->validated('fleet_vehicle_id'),
            'driver_id' => (int) $this->validated('driver_id'),
            'gallons' => FuelDecimal::gallons($this->validated('gallons')),
            'odometer' => (int) $this->validated('odometer'),
            'odometer_confirmed' => $this->boolean('odometer_confirmed'),
            'meter_start' => $meterStart === null ? null : FuelDecimal::gallons($meterStart),
            'meter_end' => $meterEnd === null ? null : FuelDecimal::gallons($meterEnd),
        ];
    }
}
