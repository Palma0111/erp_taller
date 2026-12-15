<?php

namespace App\Modules\Fuel\Integrations;

use App\Modules\Fuel\Enums\FuelType;

/**
 * Un vehículo de la flota tal como lo entrega el proveedor.
 *
 * Los campos son tolerantes (casi todos admiten null) para poder representar
 * un registro incompleto; problems() dice qué le falta para sincronizarlo.
 */
final class FleetVehicleData
{
    public function __construct(
        public readonly ?string $externalId,
        public readonly ?string $plate,
        public readonly ?string $brand,
        public readonly ?string $model,
        public readonly ?int $year,
        /** Combustible tal como llega; fuelType() lo interpreta. */
        public readonly ?string $fuelTypeValue,
        /** Capacidad del tanque en galones, con 3 decimales, si la trae. */
        public readonly ?string $tankCapacity,
        /** Odómetro en km, si lo trae. */
        public readonly ?int $odometer,
        /** external_id del conductor asignado, si lo trae. */
        public readonly ?string $driverExternalId,
        public readonly bool $active,
    ) {}

    /**
     * Desde un registro con las claves del contrato. Los textos vacíos pasan a
     * null y los números que no se pueden leer, también.
     *
     * @param  array<string, mixed>  $record
     */
    public static function fromArray(array $record): self
    {
        return new self(
            externalId: Field::text($record['external_id'] ?? null),
            plate: Field::text($record['plate'] ?? null),
            brand: Field::text($record['brand'] ?? null),
            model: Field::text($record['model'] ?? null),
            year: Field::positiveInt($record['year'] ?? null),
            fuelTypeValue: Field::text($record['fuel_type'] ?? null),
            tankCapacity: Field::gallons($record['tank_capacity'] ?? null),
            odometer: Field::nonNegativeInt($record['odometer'] ?? null),
            driverExternalId: Field::text($record['driver_external_id'] ?? null),
            active: Field::boolean($record['active'] ?? true),
        );
    }

    public function fuelType(): ?FuelType
    {
        return $this->fuelTypeValue === null ? null : FuelType::tryFrom($this->fuelTypeValue);
    }

    /**
     * Lo que impide sincronizar el registro, en español. Vacío si es válido.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        if ($this->externalId === null) {
            $problems[] = 'No trae identificador externo.';
        }
        if ($this->plate === null) {
            $problems[] = 'No trae placa.';
        }
        if ($this->fuelTypeValue === null) {
            $problems[] = 'No trae tipo de combustible.';
        } elseif ($this->fuelType() === null) {
            $problems[] = "El combustible «{$this->fuelTypeValue}» no es diésel, regular ni especial.";
        }

        return $problems;
    }

    /**
     * Con las claves del contrato.
     *
     * @return array{external_id: ?string, plate: ?string, brand: ?string, model: ?string, year: ?int, fuel_type: ?string, tank_capacity: ?string, odometer: ?int, driver_external_id: ?string, active: bool}
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'plate' => $this->plate,
            'brand' => $this->brand,
            'model' => $this->model,
            'year' => $this->year,
            'fuel_type' => $this->fuelTypeValue,
            'tank_capacity' => $this->tankCapacity,
            'odometer' => $this->odometer,
            'driver_external_id' => $this->driverExternalId,
            'active' => $this->active,
        ];
    }

    /** Huella del contenido: cambia solo si cambia algún dato del proveedor. */
    public function contentHash(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }
}
