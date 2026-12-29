<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Exceptions\FleetSyncInProgressException;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Repositories\FleetRepository;
use App\Modules\Fuel\Services\FleetSyncService;
use App\Modules\Fuel\Support\FleetMockStore;
use App\Modules\WorkOrders\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Sincronización de la flota y los conductores contra el proveedor simulado
 * (Issue #69).
 */
class FleetSyncServiceTest extends TestCase
{
    use RefreshDatabase;
    use UsesFleetMockFolder;

    private const NO_CHANGES = ['created' => 0, 'updated' => 0, 'reactivated' => 0, 'deactivated' => 0, 'skipped' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleetMockFolder();
        FleetMockStore::fromConfig()->reset();
    }

    protected function tearDown(): void
    {
        $this->tearDownFleetMockFolder();
        parent::tearDown();
    }

    private function sync(): FleetSyncRun
    {
        return $this->app->make(FleetSyncService::class)->sync(FleetSyncTrigger::Command);
    }

    private function vehicle(string $externalId): FleetVehicle
    {
        return FleetVehicle::query()->where('external_id', $externalId)->sole();
    }

    private function driver(string $externalId): Driver
    {
        return Driver::query()->where('external_id', $externalId)->sole();
    }

    /**
     * Cambia un registro de la API simulada.
     *
     * @param  array<string, mixed>  $changes
     */
    private function changeMock(string $file, string $externalId, array $changes): void
    {
        $records = array_map(
            fn (array $record): array => $record['external_id'] === $externalId ? [...$record, ...$changes] : $record,
            $this->mockRecords($file),
        );
        $this->writeMockRecords($file, $records);
    }

    private function removeFromMock(string $file, string $externalId): void
    {
        $this->writeMockRecords($file, array_values(array_filter(
            $this->mockRecords($file),
            fn (array $record): bool => $record['external_id'] !== $externalId,
        )));
    }

    /**
     * @param  list<mixed>  $records
     */
    private function appendToMock(string $file, array ...$records): void
    {
        $this->writeMockRecords($file, [...$this->mockRecords($file), ...$records]);
    }

    // --- Primera sincronización ---------------------------------------------

    public function test_the_first_sync_copies_every_vehicle_and_driver(): void
    {
        $user = User::factory()->create();

        $run = $this->app->make(FleetSyncService::class)->sync(FleetSyncTrigger::Manual, $user);

        $this->assertSame(FleetSyncStatus::Succeeded, $run->status);
        $this->assertSame(FleetSyncTrigger::Manual, $run->trigger);
        $this->assertSame($user->id, $run->triggered_by);
        $this->assertNotNull($run->finished_at);
        $this->assertNull($run->error);
        $this->assertSame([...self::NO_CHANGES, 'created' => 15], $run->summary['vehicles']);
        $this->assertSame([...self::NO_CHANGES, 'created' => 10], $run->summary['drivers']);
        $this->assertNull($run->skipped);
        $this->assertDatabaseCount('fleet_vehicles', 15);
        $this->assertDatabaseCount('drivers', 10);
    }

    public function test_copies_the_provider_data_and_resolves_the_driver(): void
    {
        $this->sync();

        $vehicle = $this->vehicle('FL-0001');
        $this->assertSame('C123456', $vehicle->plate);
        $this->assertSame('Isuzu', $vehicle->brand);
        $this->assertSame('NPR', $vehicle->model);
        $this->assertSame(2019, $vehicle->year);
        $this->assertSame(FuelType::Diesel, $vehicle->fuel_type);
        $this->assertSame('26.400', $vehicle->provider_tank_capacity);
        $this->assertSame(184250, $vehicle->odometer);
        $this->assertSame('CD-0001', $vehicle->driver_external_id);
        $this->assertSame($this->driver('CD-0001')->id, $vehicle->driver_id);
        $this->assertTrue($vehicle->is_active);
        $this->assertNotNull($vehicle->synced_at);
        $this->assertSame(64, strlen($vehicle->content_hash));

        $driver = $this->driver('CD-0002');
        $this->assertSame('María Elena Hernández', $driver->name);
        $this->assertSame('LIC-0210-220791', $driver->license_number);
    }

    public function test_plates_are_normalized(): void
    {
        $this->sync();

        $this->assertSame('C204118', $this->vehicle('FL-0002')->plate);
        $this->assertSame('P487201', $this->vehicle('FL-0004')->plate);
        $this->assertSame('P318455', $this->vehicle('FL-0010')->plate);
    }

    public function test_records_that_come_inactive_are_created_inactive(): void
    {
        $this->sync();

        $this->assertFalse($this->vehicle('FL-0015')->is_active);
        $this->assertFalse($this->driver('CD-0010')->is_active);
        // Un vehículo inactivo conserva a su conductor, aunque también esté inactivo.
        $this->assertSame($this->driver('CD-0010')->id, $this->vehicle('FL-0015')->driver_id);
    }

    // --- Sincronizaciones siguientes ----------------------------------------

    public function test_syncing_again_without_changes_writes_nothing(): void
    {
        $this->sync();
        $before = FleetVehicle::query()->orderBy('id')->get(['id', 'updated_at', 'synced_at'])->toArray();
        $driversBefore = Driver::query()->orderBy('id')->get(['id', 'updated_at', 'synced_at'])->toArray();
        $this->travel(5)->minutes();

        $run = $this->sync();

        $this->assertSame(self::NO_CHANGES, $run->summary['vehicles']);
        $this->assertSame(self::NO_CHANGES, $run->summary['drivers']);
        $this->assertSame($before, FleetVehicle::query()->orderBy('id')->get(['id', 'updated_at', 'synced_at'])->toArray());
        $this->assertSame($driversBefore, Driver::query()->orderBy('id')->get(['id', 'updated_at', 'synced_at'])->toArray());
    }

    public function test_a_changed_record_is_updated(): void
    {
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'modificar', '--id' => 'FL-0003'])->assertSuccessful();
        $this->changeMock('drivers.json', 'CD-0005', ['name' => 'Luis F. Guevara']);

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'updated' => 1], $run->summary['vehicles']);
        $this->assertSame([...self::NO_CHANGES, 'updated' => 1], $run->summary['drivers']);
        $vehicle = $this->vehicle('FL-0003');
        $this->assertSame(58970, $vehicle->odometer);
        $this->assertSame($this->driver('CD-0004')->id, $vehicle->driver_id);
        $this->assertSame('Luis F. Guevara', $this->driver('CD-0005')->name);
    }

    public function test_a_record_that_no_longer_comes_is_deactivated_not_deleted(): void
    {
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--id' => 'FL-0005'])->assertSuccessful();
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--conductor' => true, '--id' => 'CD-0003'])->assertSuccessful();

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'deactivated' => 1], $run->summary['vehicles']);
        $this->assertSame([...self::NO_CHANGES, 'deactivated' => 1], $run->summary['drivers']);
        $this->assertDatabaseCount('fleet_vehicles', 15);
        $this->assertFalse($this->vehicle('FL-0005')->is_active);
        $this->assertFalse($this->driver('CD-0003')->is_active);
        // El vehículo que lo tenía asignado lo conserva: el dato sigue igual en el proveedor.
        $this->assertSame($this->driver('CD-0003')->id, $this->vehicle('FL-0003')->driver_id);
    }

    public function test_a_record_that_comes_back_is_reactivated(): void
    {
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--id' => 'FL-0005'])->assertSuccessful();
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'reiniciar'])->assertSuccessful();

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'reactivated' => 1], $run->summary['vehicles']);
        $this->assertTrue($this->vehicle('FL-0005')->is_active);
    }

    public function test_the_active_flag_of_the_provider_deactivates_and_reactivates(): void
    {
        $this->sync();
        $this->changeMock('drivers.json', 'CD-0002', ['active' => false]);
        $this->changeMock('drivers.json', 'CD-0010', ['active' => true]);

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'reactivated' => 1, 'deactivated' => 1], $run->summary['drivers']);
        $this->assertFalse($this->driver('CD-0002')->is_active);
        $this->assertTrue($this->driver('CD-0010')->is_active);
    }

    public function test_a_new_record_is_created_on_a_later_sync(): void
    {
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'agregar'])->assertSuccessful();

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'created' => 1], $run->summary['vehicles']);
        $this->assertSame('P900016', $this->vehicle('FL-0016')->plate);
    }

    public function test_a_new_driver_from_the_api_does_not_change_the_driver_of_its_work_orders(): void
    {
        $this->sync();
        $vehicle = $this->vehicle('FL-0003');
        $previousDriverId = $vehicle->driver_id;
        $order = WorkOrder::factory()->for($vehicle, 'vehicle')->create();
        $this->artisan('fleet:mock', ['accion' => 'modificar', '--id' => 'FL-0003'])->assertSuccessful();

        $this->sync();

        $this->assertNotSame($previousDriverId, $this->vehicle('FL-0003')->driver_id);
        $this->assertSame($previousDriverId, $order->fresh()->driver_id);
    }

    public function test_a_driver_that_appears_later_gets_assigned(): void
    {
        $this->changeMock('vehicles.json', 'FL-0008', ['driver_external_id' => 'CD-0011']);
        $this->sync();
        $this->assertNull($this->vehicle('FL-0008')->driver_id);
        $this->artisan('fleet:mock', ['accion' => 'agregar', '--conductor' => true])->assertSuccessful();

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'created' => 1], $run->summary['drivers']);
        $this->assertSame([...self::NO_CHANGES, 'updated' => 1], $run->summary['vehicles']);
        $this->assertSame($this->driver('CD-0011')->id, $this->vehicle('FL-0008')->driver_id);
    }

    public function test_the_erp_own_data_is_never_overwritten(): void
    {
        $this->sync();
        $this->vehicle('FL-0012')->update(['local_tank_capacity' => '11.900', 'expected_km_per_gallon' => '38.50']);
        $this->changeMock('vehicles.json', 'FL-0012', ['odometer' => 12000, 'tank_capacity' => '12.000']);

        $this->sync();

        $vehicle = $this->vehicle('FL-0012');
        $this->assertSame(12000, $vehicle->odometer);
        $this->assertSame('12.000', $vehicle->provider_tank_capacity);
        $this->assertSame('11.900', $vehicle->local_tank_capacity);
        $this->assertSame('38.50', $vehicle->expected_km_per_gallon);
    }

    // --- Listas vacías ------------------------------------------------------

    /**
     * @return array<string, array{string, list<array<string, mixed>>, string}>
     */
    public static function emptyLists(): array
    {
        return [
            'sin vehículos' => ['vehicles.json', [], 'vehículos'],
            'sin conductores' => ['drivers.json', [], 'conductores'],
            'vehículos sin identificador' => ['vehicles.json', [['plate' => 'P100001', 'fuel_type' => 'diesel']], 'vehículos'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $records
     */
    #[DataProvider('emptyLists')]
    public function test_an_empty_list_fails_and_changes_nothing(string $file, array $records, string $missing): void
    {
        $this->sync();
        $vehicles = FleetVehicle::query()->where('is_active', true)->count();
        $drivers = Driver::query()->where('is_active', true)->count();
        $this->changeMock('vehicles.json', 'FL-0001', ['odometer' => 190000]);
        $this->writeMockRecords($file, $records);

        $run = $this->sync();

        $this->assertSame(FleetSyncStatus::Failed, $run->status);
        $this->assertSame("El proveedor de la flota respondió sin {$missing}; no se cambió nada, para no desactivarlos a todos.", $run->error);
        $this->assertNull($run->summary);
        $this->assertSame($vehicles, FleetVehicle::query()->where('is_active', true)->count());
        $this->assertSame($drivers, Driver::query()->where('is_active', true)->count());
        $this->assertSame(184250, $this->vehicle('FL-0001')->odometer);
    }

    public function test_empty_lists_are_fine_when_there_is_nothing_to_deactivate(): void
    {
        $this->writeMockRecords('vehicles.json', []);
        $this->writeMockRecords('drivers.json', []);

        $this->assertSame(FleetSyncStatus::Succeeded, $this->sync()->status);
    }

    // --- Registros inválidos ------------------------------------------------

    public function test_invalid_records_are_skipped_and_logged(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'invalido'])->assertSuccessful();
        $this->artisan('fleet:mock', ['accion' => 'invalido', '--conductor' => true])->assertSuccessful();

        $run = $this->sync();

        $this->assertSame(FleetSyncStatus::Succeeded, $run->status);
        $this->assertSame([...self::NO_CHANGES, 'created' => 15, 'skipped' => 2], $run->summary['vehicles']);
        $this->assertSame([...self::NO_CHANGES, 'created' => 10, 'skipped' => 1], $run->summary['drivers']);
        $this->assertSame([
            ['type' => 'driver', 'external_id' => 'CD-0011', 'problems' => ['No trae nombre.']],
            ['type' => 'vehicle', 'external_id' => 'FL-0016', 'problems' => ['No trae placa.']],
            ['type' => 'vehicle', 'external_id' => 'FL-0017', 'problems' => ['El combustible «glp» no es diésel, regular ni especial.']],
        ], $run->skipped);
        $this->assertDatabaseMissing('fleet_vehicles', ['external_id' => 'FL-0016']);
        $this->assertDatabaseMissing('drivers', ['external_id' => 'CD-0011']);
    }

    public function test_a_record_that_becomes_invalid_keeps_its_copy_as_it_was(): void
    {
        $this->sync();
        $this->changeMock('vehicles.json', 'FL-0001', ['plate' => '', 'odometer' => 999999]);

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'skipped' => 1], $run->summary['vehicles']);
        $vehicle = $this->vehicle('FL-0001');
        $this->assertTrue($vehicle->is_active);
        $this->assertSame('C123456', $vehicle->plate);
        $this->assertSame(184250, $vehicle->odometer);
    }

    public function test_a_plate_made_only_of_separators_is_invalid(): void
    {
        $this->appendToMock('vehicles.json', ['external_id' => 'FL-0100', 'plate' => ' - ', 'fuel_type' => 'diesel']);

        $run = $this->sync();

        $this->assertSame(
            [['type' => 'vehicle', 'external_id' => 'FL-0100', 'problems' => ['La placa «-» no es válida.']]],
            $run->skipped,
        );
    }

    public function test_a_repeated_external_id_uses_the_first_record(): void
    {
        $this->appendToMock('vehicles.json', ['external_id' => 'FL-0001', 'plate' => 'P000001', 'fuel_type' => 'regular']);

        $run = $this->sync();

        $this->assertSame([...self::NO_CHANGES, 'created' => 15, 'skipped' => 1], $run->summary['vehicles']);
        $this->assertSame(['El identificador FL-0001 viene repetido; se usó el primero.'], $run->skipped[0]['problems']);
        $this->assertSame('C123456', $this->vehicle('FL-0001')->plate);
    }

    public function test_data_that_does_not_fit_is_trimmed_or_left_empty(): void
    {
        $this->appendToMock('vehicles.json', [
            'external_id' => 'FL-0100',
            'plate' => 'P100100',
            'brand' => str_repeat('M', 60),
            'year' => 1800,
            'fuel_type' => 'regular',
        ]);
        $this->appendToMock('vehicles.json', ['external_id' => str_repeat('X', 65), 'plate' => 'P100101', 'fuel_type' => 'regular']);

        $run = $this->sync();

        $vehicle = $this->vehicle('FL-0100');
        $this->assertSame(str_repeat('M', 50), $vehicle->brand);
        $this->assertNull($vehicle->year);
        $this->assertSame(['El identificador externo tiene más de 64 caracteres.'], $run->skipped[0]['problems']);
    }

    // --- Fallas -------------------------------------------------------------

    public function test_when_the_provider_fails_nothing_changes_and_the_error_is_logged(): void
    {
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'retirar', '--id' => 'FL-0005'])->assertSuccessful();
        $this->artisan('fleet:mock', ['accion' => 'caida'])->assertSuccessful();
        $before = FleetVehicle::query()->orderBy('id')->get()->toArray();

        $run = $this->sync();

        $this->assertSame(FleetSyncStatus::Failed, $run->status);
        $this->assertNotNull($run->finished_at);
        $this->assertNull($run->summary);
        $this->assertStringContainsString('El proveedor de la flota no está disponible', (string) $run->error);
        $this->assertSame($before, FleetVehicle::query()->orderBy('id')->get()->toArray());
        $this->assertTrue($this->vehicle('FL-0005')->is_active);
    }

    public function test_an_error_while_saving_rolls_everything_back(): void
    {
        Exceptions::fake();
        $repository = $this->partialMock(FleetRepository::class);
        $repository->shouldReceive('vehiclesByExternalId')->andThrow(new RuntimeException('Se cayó la base.'));

        $run = $this->sync();

        $this->assertSame(FleetSyncStatus::Failed, $run->status);
        $this->assertSame('No se pudieron guardar los datos de la flota; no se cambió nada. El detalle quedó en el registro del servidor.', $run->error);
        // Los conductores ya se habían escrito dentro de la transacción.
        $this->assertDatabaseCount('drivers', 0);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_two_syncs_cannot_run_at_the_same_time(): void
    {
        $lock = Cache::lock(FleetSyncService::LOCK_NAME, 60);
        $lock->get();

        try {
            $this->sync();
            $this->fail('La segunda sincronización debía rechazarse.');
        } catch (FleetSyncInProgressException $e) {
            $this->assertSame('FLEET_SYNC_IN_PROGRESS', $e->errorCode());
        } finally {
            $lock->release();
        }

        $this->assertDatabaseCount('fleet_sync_runs', 0);
        $this->assertSame(FleetSyncStatus::Succeeded, $this->sync()->status);
    }

    public function test_the_whole_sync_uses_a_constant_number_of_queries_per_record(): void
    {
        $this->sync();
        $this->artisan('fleet:mock', ['accion' => 'agregar'])->assertSuccessful();

        DB::enableQueryLog();
        $this->sync();

        // Lecturas fijas más una escritura por el vehículo nuevo y las de la bitácora.
        $this->assertLessThan(15, count(DB::getQueryLog()));
    }
}
