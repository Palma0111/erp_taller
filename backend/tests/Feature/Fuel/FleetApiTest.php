<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Services\FleetSyncService;
use App\Modules\Fuel\Support\FleetMockStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rutas de la flota, los conductores y la sincronización (Issue #69).
 */
class FleetApiTest extends TestCase
{
    use RefreshDatabase;
    use UsesFleetMockFolder;

    private const VEHICLE_JSON_STRUCTURE = [
        'id', 'external_id', 'plate', 'brand', 'model', 'year', 'fuel_type', 'fuel_type_label', 'odometer',
        'driver_external_id', 'provider_tank_capacity', 'local_tank_capacity', 'tank_capacity',
        'tank_capacity_source', 'expected_km_per_gallon', 'is_active', 'synced_at', 'created_at', 'updated_at',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpFleetMockFolder();
        FleetMockStore::fromConfig()->reset();
        $this->actingAsUser();
    }

    protected function tearDown(): void
    {
        $this->tearDownFleetMockFolder();
        parent::tearDown();
    }

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->role($role)->create();
        Sanctum::actingAs($user);

        return $user;
    }

    // --- GET /api/fleet/vehicles --------------------------------------------

    public function test_index_lists_active_vehicles_by_plate_with_their_driver(): void
    {
        $driver = Driver::factory()->create(['name' => 'Ana López']);
        FleetVehicle::factory()->create(['plate' => 'P200000', 'driver_id' => $driver->id]);
        FleetVehicle::factory()->create(['plate' => 'C100000']);
        FleetVehicle::factory()->inactive()->create(['plate' => 'A000000']);

        $this->getJson('/api/fleet/vehicles')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => [...self::VEHICLE_JSON_STRUCTURE, 'driver']], 'links', 'meta'])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.*.plate', ['C100000', 'P200000'])
            ->assertJsonPath('data.0.driver', null)
            ->assertJsonPath('data.1.driver.name', 'Ana López')
            ->assertJsonPath('data.1.fuel_type', 'diesel')
            ->assertJsonPath('data.1.fuel_type_label', 'Diésel');
    }

    public function test_index_can_include_inactive_vehicles(): void
    {
        FleetVehicle::factory()->create(['plate' => 'P200000']);
        FleetVehicle::factory()->inactive()->create(['plate' => 'A000000']);

        $this->getJson('/api/fleet/vehicles?include_inactive=1')
            ->assertOk()
            ->assertJsonPath('data.*.plate', ['A000000', 'P200000'])
            ->assertJsonPath('data.0.is_active', false);
    }

    public function test_index_searches_by_plate_written_any_way_brand_model_or_external_id(): void
    {
        FleetVehicle::factory()->create(['external_id' => 'FL-0001', 'plate' => 'P487201', 'brand' => 'Nissan', 'model' => 'Frontier']);
        FleetVehicle::factory()->create(['external_id' => 'FL-0002', 'plate' => 'C123456', 'brand' => 'Isuzu', 'model' => 'NPR']);

        $this->getJson('/api/fleet/vehicles?search='.urlencode('p 487-2'))->assertJsonPath('data.*.external_id', ['FL-0001']);
        $this->getJson('/api/fleet/vehicles?search=isuzu')->assertJsonPath('data.*.external_id', ['FL-0002']);
        $this->getJson('/api/fleet/vehicles?search=front')->assertJsonPath('data.*.external_id', ['FL-0001']);
        $this->getJson('/api/fleet/vehicles?search=FL-0002')->assertJsonPath('data.*.external_id', ['FL-0002']);
        $this->getJson('/api/fleet/vehicles?search=%25')->assertJsonPath('meta.total', 0);
    }

    public function test_index_searches_by_the_current_active_driver(): void
    {
        $jose = Driver::factory()->create(['name' => 'José Martínez']);
        $maria = Driver::factory()->create(['name' => 'María Hernández']);
        $vehicle = FleetVehicle::factory()->create(['plate' => 'P100000']);
        $vehicle->forceFill(['driver_id' => $jose->id])->save();
        FleetVehicle::factory()->create(['plate' => 'P200000']);

        $this->getJson('/api/fleet/vehicles?search='.urlencode('jose mart'))->assertJsonPath('data.*.plate', ['P100000']);

        // Le asignan otro conductor: lo encuentra el nuevo y ya no el anterior.
        $vehicle->forceFill(['driver_id' => $maria->id])->save();
        $this->getJson('/api/fleet/vehicles?search=jose')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/fleet/vehicles?search=maria')->assertJsonPath('data.*.plate', ['P100000']);

        // Un conductor que ya no está no encuentra nada, ni incluyendo vehículos inactivos.
        $maria->forceFill(['is_active' => false])->save();
        $this->getJson('/api/fleet/vehicles?search=maria&include_inactive=1')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/fleet/vehicles?search=P100000')->assertJsonPath('meta.total', 1);
    }

    public function test_index_filters_by_fuel_type(): void
    {
        FleetVehicle::factory()->fuel(FuelType::Diesel)->create(['plate' => 'P100000']);
        FleetVehicle::factory()->fuel(FuelType::Special)->create(['plate' => 'P200000']);

        $this->getJson('/api/fleet/vehicles?fuel_type=special')
            ->assertOk()
            ->assertJsonPath('data.*.plate', ['P200000']);

        $this->getJson('/api/fleet/vehicles?fuel_type=glp')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'fuel_type')
            ->assertJsonPath('error.details.0.message', 'El valor del campo combustible no es válido.');
    }

    // --- GET /api/fleet/vehicles/{id} ---------------------------------------

    public function test_show_returns_the_vehicle_with_its_current_driver(): void
    {
        $driver = Driver::factory()->inactive()->create(['external_id' => 'CD-0003', 'name' => 'Carlos Rivas']);
        $vehicle = FleetVehicle::factory()->create([
            'plate' => 'P512330',
            'driver_external_id' => 'CD-0003',
            'driver_id' => $driver->id,
        ]);

        $this->getJson("/api/fleet/vehicles/{$vehicle->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => [...self::VEHICLE_JSON_STRUCTURE, 'driver']])
            ->assertJsonMissingPath('data.workshop_vehicle')
            ->assertJsonPath('data.driver', ['id' => $driver->id, 'external_id' => 'CD-0003', 'name' => 'Carlos Rivas', 'is_active' => false]);
    }

    // --- GET /api/fleet/vehicles/search?plate= ------------------------------

    public function test_search_finds_the_vehicle_by_its_exact_plate_written_any_way(): void
    {
        $vehicle = FleetVehicle::factory()->create(['plate' => 'P512330']);
        FleetVehicle::factory()->create(['plate' => 'P5123300']);

        $this->getJson('/api/fleet/vehicles/search?plate=p-512 330')
            ->assertOk()
            ->assertJsonPath('data.id', $vehicle->id)
            ->assertJsonPath('data.plate', 'P512330');
    }

    public function test_search_prefers_the_active_vehicle_when_the_plate_repeats(): void
    {
        FleetVehicle::factory()->inactive()->create(['plate' => 'P512330']);
        $active = FleetVehicle::factory()->create(['plate' => 'P512330']);

        $this->getJson('/api/fleet/vehicles/search?plate=P512330')
            ->assertOk()
            ->assertJsonPath('data.id', $active->id);
    }

    public function test_search_without_a_match_returns_not_found(): void
    {
        $this->getJson('/api/fleet/vehicles/search?plate=P000001')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FLEET_VEHICLE_NOT_FOUND');
    }

    public function test_search_requires_a_valid_plate(): void
    {
        $this->getJson('/api/fleet/vehicles/search?plate=P*1')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'plate');
    }

    public function test_the_tank_capacity_is_the_provider_one_or_else_the_local_one(): void
    {
        $fromProvider = FleetVehicle::factory()->create(['provider_tank_capacity' => '21.1', 'local_tank_capacity' => '20']);
        $local = FleetVehicle::factory()->create(['provider_tank_capacity' => null, 'local_tank_capacity' => '11.9']);
        $none = FleetVehicle::factory()->create(['provider_tank_capacity' => null]);

        $this->getJson("/api/fleet/vehicles/{$fromProvider->id}")
            ->assertJsonPath('data.provider_tank_capacity', '21.100')
            ->assertJsonPath('data.local_tank_capacity', '20.000')
            ->assertJsonPath('data.tank_capacity', '21.100')
            ->assertJsonPath('data.tank_capacity_source', 'provider');
        $this->getJson("/api/fleet/vehicles/{$local->id}")
            ->assertJsonPath('data.tank_capacity', '11.900')
            ->assertJsonPath('data.tank_capacity_source', 'local');
        $this->getJson("/api/fleet/vehicles/{$none->id}")
            ->assertJsonPath('data.tank_capacity', null)
            ->assertJsonPath('data.tank_capacity_source', null);
    }

    public function test_show_responds_404_for_an_unknown_vehicle(): void
    {
        $this->getJson('/api/fleet/vehicles/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FLEET_VEHICLE_NOT_FOUND')
            ->assertJsonPath('error.message', 'Vehículo de la flota no encontrado.');
    }

    // --- PATCH /api/fleet/vehicles/{id} -------------------------------------

    public function test_patch_changes_only_the_fields_sent(): void
    {
        $vehicle = FleetVehicle::factory()->create(['local_tank_capacity' => '10', 'expected_km_per_gallon' => '30']);

        $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", ['expected_km_per_gallon' => 32.5])
            ->assertOk()
            ->assertJsonPath('data.expected_km_per_gallon', '32.50')
            ->assertJsonPath('data.local_tank_capacity', '10.000');

        $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", ['local_tank_capacity' => '13.205'])
            ->assertOk()
            ->assertJsonPath('data.local_tank_capacity', '13.205')
            ->assertJsonPath('data.expected_km_per_gallon', '32.50');
    }

    public function test_patch_with_null_empties_the_field(): void
    {
        $vehicle = FleetVehicle::factory()->create(['local_tank_capacity' => '10', 'expected_km_per_gallon' => '30']);

        $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", ['local_tank_capacity' => null])
            ->assertOk()
            ->assertJsonPath('data.local_tank_capacity', null)
            ->assertJsonPath('data.expected_km_per_gallon', '30.00');
    }

    public function test_patch_ignores_the_provider_data(): void
    {
        $vehicle = FleetVehicle::factory()->create(['plate' => 'P100000', 'odometer' => 5000, 'is_active' => true]);

        $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", [
            'expected_km_per_gallon' => '30',
            'plate' => 'P999999',
            'odometer' => 1,
            'is_active' => false,
            'provider_tank_capacity' => '99',
        ])->assertOk();

        $vehicle->refresh();
        $this->assertSame('P100000', $vehicle->plate);
        $this->assertSame(5000, $vehicle->odometer);
        $this->assertTrue($vehicle->is_active);
        $this->assertSame('21.100', $vehicle->provider_tank_capacity);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidPatches(): array
    {
        return [
            'sin datos' => [[], 'local_tank_capacity', 'Envía la capacidad del tanque, el rendimiento esperado o ambos.'],
            'capacidad en cero' => [['local_tank_capacity' => 0], 'local_tank_capacity', 'El campo capacidad del tanque debe ser mayor que 0.'],
            'capacidad con 4 decimales' => [['local_tank_capacity' => '10.1234'], 'local_tank_capacity', 'El campo capacidad del tanque tiene más decimales de los permitidos.'],
            'capacidad no numérica' => [['local_tank_capacity' => 'mucho'], 'local_tank_capacity', 'El campo capacidad del tanque debe ser un número.'],
            'rendimiento con 3 decimales' => [['expected_km_per_gallon' => '30.125'], 'expected_km_per_gallon', 'El campo rendimiento esperado tiene más decimales de los permitidos.'],
            'rendimiento negativo' => [['expected_km_per_gallon' => -1], 'expected_km_per_gallon', 'El campo rendimiento esperado debe ser mayor que 0.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('invalidPatches')]
    public function test_patch_validates_the_own_data(array $body, string $field, string $message): void
    {
        $vehicle = FleetVehicle::factory()->create();

        $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", $body)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', $field)
            ->assertJsonPath('error.details.0.message', $message);
    }

    public function test_patch_responds_404_for_an_unknown_vehicle(): void
    {
        $this->patchJson('/api/fleet/vehicles/999999', ['expected_km_per_gallon' => 30])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FLEET_VEHICLE_NOT_FOUND');
    }

    public function test_the_next_sync_keeps_what_patch_saved(): void
    {
        $this->app->make(FleetSyncService::class)->sync(FleetSyncTrigger::Command);
        $vehicle = FleetVehicle::query()->where('external_id', 'FL-0013')->sole();
        $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", ['local_tank_capacity' => '15.300'])->assertOk();
        $this->artisan('fleet:mock', ['accion' => 'modificar', '--id' => 'FL-0013'])->assertSuccessful();

        $this->postJson('/api/fleet/sync')->assertOk()->assertJsonPath('data.summary.vehicles.updated', 1);

        $this->getJson("/api/fleet/vehicles/{$vehicle->id}")
            ->assertJsonPath('data.local_tank_capacity', '15.300')
            ->assertJsonPath('data.tank_capacity_source', 'local')
            ->assertJsonPath('data.odometer', 46140);
    }

    // --- GET /api/fleet/drivers ---------------------------------------------

    public function test_drivers_lists_active_drivers_by_name_and_searches(): void
    {
        Driver::factory()->create(['name' => 'María Hernández', 'license_number' => 'LIC-0210-220791']);
        Driver::factory()->create(['name' => 'José Martínez', 'external_id' => 'CD-0001']);
        Driver::factory()->inactive()->create(['name' => 'Óscar Pineda']);

        $this->getJson('/api/fleet/drivers')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => ['id', 'external_id', 'name', 'license_number', 'is_active', 'synced_at']], 'meta'])
            ->assertJsonPath('data.*.name', ['José Martínez', 'María Hernández']);
        $this->getJson('/api/fleet/drivers?include_inactive=1')->assertJsonPath('meta.total', 3);
        $this->getJson('/api/fleet/drivers?search=0210')->assertJsonPath('data.*.name', ['María Hernández']);
        $this->getJson('/api/fleet/drivers?search=cd-0001')->assertJsonPath('data.*.name', ['José Martínez']);
        $this->getJson('/api/fleet/drivers?search=pineda&include_inactive=1')->assertJsonPath('data.0.is_active', false);
    }

    // --- POST /api/fleet/sync y GET /api/fleet/sync-runs --------------------

    public function test_sync_now_returns_the_result_and_who_asked(): void
    {
        $admin = $this->actingAsRole(Role::Admin);
        $this->artisan('fleet:mock', ['accion' => 'invalido'])->assertSuccessful();

        $this->postJson('/api/fleet/sync')
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.status_label', 'Correcta')
            ->assertJsonPath('data.trigger', 'manual')
            ->assertJsonPath('data.trigger_label', 'Manual')
            ->assertJsonPath('data.triggered_by', ['id' => $admin->id, 'name' => $admin->name])
            ->assertJsonPath('data.summary.vehicles', ['created' => 15, 'updated' => 0, 'reactivated' => 0, 'deactivated' => 0, 'skipped' => 2])
            ->assertJsonPath('data.summary.drivers.created', 10)
            ->assertJsonPath('data.skipped.0.external_id', 'FL-0016')
            ->assertJsonPath('data.skipped.0.problems', ['No trae placa.'])
            ->assertJsonPath('data.error', null);
    }

    public function test_a_failed_sync_responds_200_with_the_error(): void
    {
        $this->artisan('fleet:mock', ['accion' => 'caida'])->assertSuccessful();

        $this->postJson('/api/fleet/sync')
            ->assertOk()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.status_label', 'Fallida')
            ->assertJsonPath('data.summary', null)
            ->assertJsonPath('data.skipped', []);
        $this->assertDatabaseCount('fleet_vehicles', 0);
    }

    public function test_sync_now_while_another_runs_responds_409(): void
    {
        $lock = Cache::lock(FleetSyncService::LOCK_NAME, 60);
        $lock->get();

        $this->postJson('/api/fleet/sync')
            ->assertConflict()
            ->assertJsonPath('error.code', 'FLEET_SYNC_IN_PROGRESS')
            ->assertJsonPath('error.message', 'Ya hay una sincronización de la flota en curso. Espera a que termine.');

        $lock->release();
    }

    public function test_sync_runs_lists_the_log_from_the_newest(): void
    {
        $sync = $this->app->make(FleetSyncService::class);
        $first = $sync->sync(FleetSyncTrigger::Command);
        $this->travel(1)->hours();
        $this->artisan('fleet:mock', ['accion' => 'caida'])->assertSuccessful();
        $second = $sync->sync(FleetSyncTrigger::Command);

        $this->getJson('/api/fleet/sync-runs')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => ['id', 'trigger', 'trigger_label', 'triggered_by', 'status', 'status_label', 'started_at', 'finished_at', 'summary', 'skipped', 'error']], 'meta'])
            ->assertJsonPath('data.*.id', [$second->id, $first->id])
            ->assertJsonPath('data.0.status', 'failed')
            ->assertJsonPath('data.0.trigger_label', 'Automática')
            ->assertJsonPath('data.0.triggered_by', null);
    }

    // --- Permisos -----------------------------------------------------------

    /**
     * @return array<string, array{Role, bool}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin, true],
            'recepción' => [Role::Reception, false],
            'mecánico' => [Role::Mechanic, false],
            'encargado de inventario' => [Role::InventoryManager, false],
            'despachador' => [Role::FuelDispatcher, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_fuel_manage_syncs_and_edits_own_data(Role $role, bool $allowed): void
    {
        $this->actingAsRole($role);
        $vehicle = FleetVehicle::factory()->create();

        $sync = $this->postJson('/api/fleet/sync');
        $patch = $this->patchJson("/api/fleet/vehicles/{$vehicle->id}", ['expected_km_per_gallon' => 30]);

        if ($allowed) {
            $sync->assertOk();
            $patch->assertOk();
        } else {
            $sync->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            $patch->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            $this->assertDatabaseCount('fleet_sync_runs', 0);
        }
    }

    #[DataProvider('roles')]
    public function test_every_role_reads_the_fleet(Role $role, bool $allowed): void
    {
        // La flota es el módulo de todos: el taller le abre órdenes y combustible le despacha.
        $this->actingAsRole($role);
        $vehicle = FleetVehicle::factory()->create(['plate' => 'P512330']);

        foreach (['/api/fleet/vehicles', '/api/fleet/vehicles/search?plate=P512330', "/api/fleet/vehicles/{$vehicle->id}", '/api/fleet/drivers', '/api/fleet/sync-runs'] as $uri) {
            $this->getJson($uri)->assertOk();
        }
    }

    public function test_the_fleet_requires_a_session(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/fleet/vehicles')->assertUnauthorized();
    }
}
