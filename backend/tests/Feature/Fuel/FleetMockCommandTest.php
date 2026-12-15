<?php

namespace Tests\Feature\Fuel;

use App\Modules\Fuel\Exceptions\FleetProviderUnavailableException;
use App\Modules\Fuel\Integrations\FleetDriverData;
use App\Modules\Fuel\Integrations\FleetProvider;
use App\Modules\Fuel\Integrations\FleetVehicleData;
use App\Modules\Fuel\Support\FleetMockStore;
use Tests\TestCase;

/**
 * Comando fleet:mock, que cambia la API simulada de la flota (Issue #68).
 */
class FleetMockCommandTest extends TestCase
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

    /**
     * @return list<FleetVehicleData>
     */
    private function vehicles(): array
    {
        return $this->app->make(FleetProvider::class)->vehicles();
    }

    /**
     * @return list<FleetDriverData>
     */
    private function drivers(): array
    {
        return $this->app->make(FleetProvider::class)->drivers();
    }

    private function vehicle(string $externalId): ?FleetVehicleData
    {
        foreach ($this->vehicles() as $vehicle) {
            if ($vehicle->externalId === $externalId) {
                return $vehicle;
            }
        }

        return null;
    }

    public function test_reset_copies_the_initial_data_from_the_repository(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'reiniciar'])
            ->expectsOutputToContain('Datos iniciales restaurados')
            ->assertSuccessful();

        $this->assertFileEquals(database_path('data/fleet-mock/vehicles.json'), $this->mockPath.'/vehicles.json');
        $this->assertFileEquals(database_path('data/fleet-mock/drivers.json'), $this->mockPath.'/drivers.json');
    }

    public function test_reset_undoes_every_change_and_the_outage(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'agregar'])->assertSuccessful();
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--conductor' => true])->assertSuccessful();
        $this->artisan('fleet:mock', ['accion' => 'caida'])->assertSuccessful();

        $this->artisan('fleet:mock', ['accion' => 'reiniciar'])->assertSuccessful();

        $this->assertCount(15, $this->vehicles());
        $this->assertCount(10, $this->drivers());
    }

    public function test_add_creates_a_valid_vehicle_with_the_next_identifier(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'agregar'])
            ->expectsOutputToContain('Vehículo agregado: FL-0016, placa P900016')
            ->assertSuccessful();
        $this->artisan('fleet:mock', ['accion' => 'agregar'])
            ->expectsOutputToContain('Vehículo agregado: FL-0017')
            ->assertSuccessful();

        $vehicles = $this->vehicles();
        $this->assertCount(17, $vehicles);
        $added = $this->vehicle('FL-0016');
        $this->assertSame([], $added->problems());
        $this->assertTrue($added->active);
        $this->assertNotSame($added->plate, $this->vehicle('FL-0017')->plate);
    }

    public function test_add_with_driver_option_creates_a_valid_driver(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'agregar', '--conductor' => true])
            ->expectsOutputToContain('Conductor agregado: CD-0011')
            ->assertSuccessful();

        $drivers = $this->drivers();
        $this->assertCount(11, $drivers);
        $this->assertSame('CD-0011', end($drivers)->externalId);
        $this->assertSame([], end($drivers)->problems());
        $this->assertCount(15, $this->vehicles());
    }

    public function test_modify_changes_the_odometer_and_the_driver_of_the_vehicle(): void
    {
        $before = $this->vehicle('FL-0003');

        $this->artisan('fleet:mock', ['accion' => 'modificar', '--id' => 'FL-0003'])
            ->expectsOutputToContain('Vehículo FL-0003 modificado: odómetro 58970 km, conductor asignado CD-0004.')
            ->assertSuccessful();

        $after = $this->vehicle('FL-0003');
        $this->assertSame($before->odometer + 250, $after->odometer);
        $this->assertSame('CD-0004', $after->driverExternalId);
        $this->assertNotSame($before->contentHash(), $after->contentHash());
        // Los demás no cambian.
        $this->assertSame(
            $this->app->make(FleetProvider::class)->vehicles()[0]->contentHash(),
            FleetVehicleData::fromArray(json_decode((string) file_get_contents(database_path('data/fleet-mock/vehicles.json')), true)['data'][0])->contentHash(),
        );
    }

    public function test_modify_without_id_changes_the_first_vehicle_even_without_odometer_or_driver(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'reiniciar'])->assertSuccessful();
        $this->writeMockRecords('vehicles.json', [
            ['external_id' => 'FL-0100', 'plate' => 'P100100', 'fuel_type' => 'regular', 'odometer' => null, 'driver_external_id' => null],
        ]);

        $this->artisan('fleet:mock', ['accion' => 'modificar'])->assertSuccessful();

        $vehicle = $this->vehicles()[0];
        $this->assertSame(250, $vehicle->odometer);
        $this->assertSame('CD-0001', $vehicle->driverExternalId);
    }

    public function test_modify_driver_changes_its_license(): void
    {
        $before = $this->drivers()[1];

        $this->artisan('fleet:mock', ['accion' => 'modificar', '--conductor' => true, '--id' => 'CD-0002'])
            ->expectsOutputToContain('Conductor CD-0002 modificado: licencia nueva')
            ->assertSuccessful();

        $after = $this->drivers()[1];
        $this->assertSame('CD-0002', $after->externalId);
        $this->assertNotSame($before->licenseNumber, $after->licenseNumber);
        $this->assertSame($before->name, $after->name);
    }

    public function test_remove_takes_the_vehicle_out_of_the_api(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--id' => 'FL-0005'])
            ->expectsOutput('Vehículo FL-0005 retirado: ya no viene en la API simulada.')
            ->assertSuccessful();

        $this->assertCount(14, $this->vehicles());
        $this->assertNull($this->vehicle('FL-0005'));
    }

    public function test_remove_without_id_takes_out_the_last_driver(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--conductor' => true])
            ->expectsOutput('Conductor CD-0010 retirado: ya no viene en la API simulada.')
            ->assertSuccessful();

        $this->assertCount(9, $this->drivers());
    }

    public function test_an_unknown_id_fails_and_changes_nothing(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--id' => 'FL-9999'])
            ->expectsOutput('No hay ningún vehículo con el identificador FL-9999 en la API simulada.')
            ->assertFailed();

        $this->assertCount(15, $this->vehicles());
    }

    public function test_invalid_adds_a_vehicle_without_plate_and_one_with_an_unknown_fuel(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'invalido'])
            ->expectsOutput('Agregados dos vehículos inválidos: FL-0016 sin placa y FL-0017 con combustible «glp».')
            ->assertSuccessful();

        $this->assertSame(['No trae placa.'], $this->vehicle('FL-0016')->problems());
        $this->assertSame(['El combustible «glp» no es diésel, regular ni especial.'], $this->vehicle('FL-0017')->problems());
    }

    public function test_invalid_with_driver_option_adds_a_driver_without_name(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'invalido', '--conductor' => true])
            ->expectsOutput('Agregado un conductor inválido: CD-0011 sin nombre.')
            ->assertSuccessful();

        $drivers = $this->drivers();
        $this->assertSame(['No trae nombre.'], end($drivers)->problems());
    }

    public function test_outage_makes_the_provider_fail_until_reset(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'caida'])
            ->expectsOutputToContain('La API simulada quedó caída')
            ->assertSuccessful();

        try {
            $this->vehicles();
            $this->fail('El proveedor debía fallar con la API caída.');
        } catch (FleetProviderUnavailableException) {
            // Esperado.
        }

        $this->artisan('fleet:mock', ['accion' => 'reiniciar'])->assertSuccessful();
        $this->assertCount(15, $this->vehicles());
    }

    public function test_changes_are_written_as_readable_json(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'agregar', '--conductor' => true])->assertSuccessful();

        $contents = (string) file_get_contents($this->mockPath.'/drivers.json');
        $this->assertStringContainsString('"name": "José Antonio Martínez"', $contents);
        $this->assertSame(11, count($this->mockRecords('drivers.json')));
    }

    public function test_rejects_an_unknown_action(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'borrar'])
            ->expectsOutput('La acción no es válida. Usa una de estas: agregar, modificar, retirar, invalido, caida, reiniciar.')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->mockPath);
    }

    public function test_does_nothing_with_a_provider_other_than_fake(): void
    {
        config(['fleet.provider' => 'http']);

        $this->artisan('fleet:mock', ['accion' => 'reiniciar'])
            ->expectsOutput('fleet:mock solo funciona con FLEET_PROVIDER=fake: no toca datos de un proveedor real.')
            ->assertFailed();

        $this->assertDirectoryDoesNotExist($this->mockPath);
        $this->assertFalse(FleetMockStore::fromConfig()->isDown());
    }
}
