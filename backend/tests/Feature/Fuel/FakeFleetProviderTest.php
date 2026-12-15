<?php

namespace Tests\Feature\Fuel;

use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Exceptions\FleetProviderUnavailableException;
use App\Modules\Fuel\Integrations\FakeFleetProvider;
use App\Modules\Fuel\Integrations\FleetDriverData;
use App\Modules\Fuel\Integrations\FleetProvider;
use App\Modules\Fuel\Integrations\FleetVehicleData;
use App\Modules\Fuel\Support\FleetMockStore;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Proveedor simulado de la flota (Issue #68).
 */
class FakeFleetProviderTest extends TestCase
{
    use UsesFleetMockFolder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleetMockFolder();
    }

    protected function tearDown(): void
    {
        $this->tearDownFleetMockFolder();
        parent::tearDown();
    }

    private function provider(): FleetProvider
    {
        return $this->app->make(FleetProvider::class);
    }

    public function test_fleet_provider_fake_resolves_the_simulated_provider(): void
    {
        $this->assertInstanceOf(FakeFleetProvider::class, $this->provider());
    }

    public function test_an_unknown_provider_fails_with_a_clear_message(): void
    {
        config(['fleet.provider' => 'otro']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('FLEET_PROVIDER «otro» no es válido.');

        $this->provider();
    }

    public function test_the_first_read_fills_the_folder_with_the_initial_data(): void
    {
        $this->assertDirectoryDoesNotExist($this->mockPath);

        $vehicles = $this->provider()->vehicles();
        $drivers = $this->provider()->drivers();

        $this->assertCount(15, $vehicles);
        $this->assertCount(10, $drivers);
        $this->assertContainsOnlyInstancesOf(FleetVehicleData::class, $vehicles);
        $this->assertContainsOnlyInstancesOf(FleetDriverData::class, $drivers);
        $this->assertFileExists($this->mockPath.'/vehicles.json');
        $this->assertFileExists($this->mockPath.'/drivers.json');
    }

    public function test_the_initial_data_is_valid_and_covers_the_cases_to_test(): void
    {
        $vehicles = $this->provider()->vehicles();
        $drivers = $this->provider()->drivers();

        foreach ($vehicles as $vehicle) {
            $this->assertSame([], $vehicle->problems(), (string) $vehicle->externalId);
        }
        foreach ($drivers as $driver) {
            $this->assertSame([], $driver->problems(), (string) $driver->externalId);
        }

        $fuelTypes = array_map(fn (FleetVehicleData $vehicle): FuelType => $vehicle->fuelType(), $vehicles);
        foreach (FuelType::cases() as $type) {
            $this->assertContains($type, $fuelTypes);
        }

        $ids = array_map(fn (FleetVehicleData $vehicle): string => (string) $vehicle->externalId, $vehicles);
        $this->assertSame($ids, array_unique($ids));

        // Hay de todo: inactivos, sin capacidad del tanque, sin odómetro, sin conductor.
        $this->assertContains(false, array_map(fn (FleetVehicleData $v): bool => $v->active, $vehicles));
        $this->assertContains(false, array_map(fn (FleetDriverData $d): bool => $d->active, $drivers));
        $this->assertContains(null, array_map(fn (FleetVehicleData $v): ?string => $v->tankCapacity, $vehicles));
        $this->assertContains(null, array_map(fn (FleetVehicleData $v): ?int => $v->odometer, $vehicles));
        $this->assertContains(null, array_map(fn (FleetVehicleData $v): ?string => $v->driverExternalId, $vehicles));

        // Los conductores asignados existen.
        $driverIds = array_map(fn (FleetDriverData $d): string => (string) $d->externalId, $drivers);
        foreach ($vehicles as $vehicle) {
            if ($vehicle->driverExternalId !== null) {
                $this->assertContains($vehicle->driverExternalId, $driverIds);
            }
        }
    }

    public function test_maps_every_field_of_the_contract(): void
    {
        $vehicle = $this->provider()->vehicles()[0];

        $this->assertSame([
            'external_id' => 'FL-0001',
            'plate' => 'C123456',
            'brand' => 'Isuzu',
            'model' => 'NPR',
            'year' => 2019,
            'fuel_type' => 'diesel',
            'tank_capacity' => '26.400',
            'odometer' => 184250,
            'driver_external_id' => 'CD-0001',
            'active' => true,
        ], $vehicle->toArray());
        $this->assertSame(FuelType::Diesel, $vehicle->fuelType());

        $this->assertSame([
            'external_id' => 'CD-0001',
            'name' => 'José Antonio Martínez',
            'license_number' => 'LIC-0614-150380',
            'active' => true,
        ], $this->provider()->drivers()[0]->toArray());
    }

    public function test_reads_the_files_on_every_call(): void
    {
        $this->provider()->vehicles();
        $this->writeMockRecords('vehicles.json', [
            ['external_id' => 'FL-0100', 'plate' => 'P100100', 'fuel_type' => 'regular'],
        ]);

        $vehicles = $this->provider()->vehicles();

        $this->assertCount(1, $vehicles);
        $this->assertSame('FL-0100', $vehicles[0]->externalId);
    }

    public function test_incomplete_records_come_through_with_their_problems(): void
    {
        FleetMockStore::fromConfig()->reset();
        $this->writeMockRecords('vehicles.json', [
            ['external_id' => 'FL-0100', 'plate' => '  ', 'fuel_type' => 'diesel'],
            ['external_id' => 'FL-0101', 'plate' => 'P100101', 'fuel_type' => 'glp'],
            ['plate' => 'P100102'],
            'no es un objeto',
        ]);

        $problems = array_map(fn (FleetVehicleData $vehicle): array => $vehicle->problems(), $this->provider()->vehicles());

        $this->assertSame([
            ['No trae placa.'],
            ['El combustible «glp» no es diésel, regular ni especial.'],
            ['No trae identificador externo.', 'No trae tipo de combustible.'],
            ['No trae identificador externo.', 'No trae placa.', 'No trae tipo de combustible.'],
        ], $problems);
    }

    public function test_when_down_it_fails_without_reading_and_reset_brings_it_back(): void
    {
        $store = FleetMockStore::fromConfig();
        $store->markDown();

        foreach (['vehicles', 'drivers'] as $method) {
            try {
                $this->provider()->{$method}();
                $this->fail("{$method}() debía fallar con la API caída.");
            } catch (FleetProviderUnavailableException $e) {
                $this->assertSame('FLEET_PROVIDER_UNAVAILABLE', $e->errorCode());
                $this->assertSame(503, $e->status());
                $this->assertStringContainsString('caída simulada', $e->getMessage());
            }
        }

        $store->reset();

        $this->assertCount(15, $this->provider()->vehicles());
    }

    public function test_a_file_that_is_not_json_makes_the_provider_unavailable(): void
    {
        FleetMockStore::fromConfig()->reset();
        file_put_contents($this->mockPath.'/drivers.json', '{"data": [');

        $this->expectException(FleetProviderUnavailableException::class);
        $this->expectExceptionMessage('drivers.json no es un JSON válido.');

        $this->provider()->drivers();
    }

    public function test_a_file_without_the_data_list_makes_the_provider_unavailable(): void
    {
        FleetMockStore::fromConfig()->reset();
        file_put_contents($this->mockPath.'/vehicles.json', '{"vehiculos": []}');

        $this->expectException(FleetProviderUnavailableException::class);
        $this->expectExceptionMessage('vehicles.json no trae la lista «data».');

        $this->provider()->vehicles();
    }
}
