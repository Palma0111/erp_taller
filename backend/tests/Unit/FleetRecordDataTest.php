<?php

namespace Tests\Unit;

use App\Modules\Fuel\Integrations\FleetDriverData;
use App\Modules\Fuel\Integrations\FleetVehicleData;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lectura tolerante de los registros del proveedor de la flota (Issue #68).
 */
class FleetRecordDataTest extends TestCase
{
    /**
     * @return array<string, array{mixed, ?string}>
     */
    public static function tankCapacities(): array
    {
        return [
            'texto con 3 decimales' => ['26.400', '26.400'],
            'entero' => [21, '21.000'],
            'texto entero' => ['21', '21.000'],
            'flotante' => [13.2, '13.200'],
            'más de 3 decimales, hacia arriba' => ['13.2085', '13.209'],
            'más de 3 decimales, hacia abajo' => ['13.2084', '13.208'],
            'con espacios' => [' 10.8 ', '10.800'],
            'cero' => ['0', null],
            'negativo' => ['-5', null],
            'no numérico' => ['veinte', null],
            'con coma' => ['10,8', null],
            'vacío' => ['', null],
            'nulo' => [null, null],
        ];
    }

    #[DataProvider('tankCapacities')]
    public function test_reads_the_tank_capacity_in_gallons_with_3_decimals(mixed $value, ?string $expected): void
    {
        $vehicle = FleetVehicleData::fromArray(['tank_capacity' => $value]);

        $this->assertSame($expected, $vehicle->tankCapacity);
    }

    public function test_texts_are_trimmed_and_empty_ones_become_null(): void
    {
        $vehicle = FleetVehicleData::fromArray([
            'external_id' => ' FL-0001 ',
            'plate' => '   ',
            'brand' => 'Isuzu',
            'model' => '',
            'driver_external_id' => null,
        ]);

        $this->assertSame('FL-0001', $vehicle->externalId);
        $this->assertNull($vehicle->plate);
        $this->assertSame('Isuzu', $vehicle->brand);
        $this->assertNull($vehicle->model);
        $this->assertNull($vehicle->driverExternalId);
    }

    public function test_a_numeric_external_id_is_read_as_text(): void
    {
        $this->assertSame('123', FleetDriverData::fromArray(['external_id' => 123])->externalId);
    }

    public function test_numbers_that_cannot_be_read_become_null(): void
    {
        $vehicle = FleetVehicleData::fromArray(['year' => 'dos mil', 'odometer' => -10]);

        $this->assertNull($vehicle->year);
        $this->assertNull($vehicle->odometer);
        $this->assertSame(0, FleetVehicleData::fromArray(['odometer' => '0'])->odometer);
        $this->assertSame(2020, FleetVehicleData::fromArray(['year' => '2020'])->year);
    }

    public function test_active_defaults_to_true_and_reads_common_forms(): void
    {
        $this->assertTrue(FleetVehicleData::fromArray([])->active);
        $this->assertFalse(FleetVehicleData::fromArray(['active' => false])->active);
        $this->assertFalse(FleetVehicleData::fromArray(['active' => 0])->active);
        $this->assertFalse(FleetDriverData::fromArray(['active' => 'false'])->active);
        $this->assertTrue(FleetDriverData::fromArray(['active' => '1'])->active);
    }

    public function test_the_hash_changes_only_when_the_data_changes(): void
    {
        $record = ['external_id' => 'CD-0001', 'name' => 'Ana', 'license_number' => 'LIC-1', 'active' => true];

        $hash = FleetDriverData::fromArray($record)->contentHash();

        $this->assertSame($hash, FleetDriverData::fromArray($record + ['otro' => 'ignorado'])->contentHash());
        $this->assertSame($hash, FleetDriverData::fromArray(['name' => ' Ana '] + $record)->contentHash());
        $this->assertNotSame($hash, FleetDriverData::fromArray(['license_number' => 'LIC-2'] + $record)->contentHash());
        $this->assertNotSame($hash, FleetDriverData::fromArray(['active' => false] + $record)->contentHash());
    }

    public function test_a_driver_needs_an_external_id_and_a_name(): void
    {
        $this->assertSame([], FleetDriverData::fromArray(['external_id' => 'CD-1', 'name' => 'Ana'])->problems());
        $this->assertSame(
            ['No trae identificador externo.', 'No trae nombre.'],
            FleetDriverData::fromArray(['license_number' => 'LIC-1'])->problems(),
        );
    }
}
