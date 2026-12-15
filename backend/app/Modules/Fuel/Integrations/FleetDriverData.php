<?php

namespace App\Modules\Fuel\Integrations;

/**
 * Un conductor tal como lo entrega el proveedor de la flota.
 *
 * Como en FleetVehicleData, los campos admiten null para representar un
 * registro incompleto; problems() dice qué le falta.
 */
final class FleetDriverData
{
    public function __construct(
        public readonly ?string $externalId,
        public readonly ?string $name,
        public readonly ?string $licenseNumber,
        public readonly bool $active,
    ) {}

    /**
     * @param  array<string, mixed>  $record
     */
    public static function fromArray(array $record): self
    {
        return new self(
            externalId: Field::text($record['external_id'] ?? null),
            name: Field::text($record['name'] ?? null),
            licenseNumber: Field::text($record['license_number'] ?? null),
            active: Field::boolean($record['active'] ?? true),
        );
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
        if ($this->name === null) {
            $problems[] = 'No trae nombre.';
        }

        return $problems;
    }

    /**
     * Con las claves del contrato.
     *
     * @return array{external_id: ?string, name: ?string, license_number: ?string, active: bool}
     */
    public function toArray(): array
    {
        return [
            'external_id' => $this->externalId,
            'name' => $this->name,
            'license_number' => $this->licenseNumber,
            'active' => $this->active,
        ];
    }

    /** Huella del contenido: cambia solo si cambia algún dato del proveedor. */
    public function contentHash(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }
}
