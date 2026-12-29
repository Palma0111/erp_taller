<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelDispatch;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rutas de los despachos y su anulación (Issue #71).
 */
class FuelDispatchApiTest extends TestCase
{
    use RefreshDatabase;

    private const DISPATCH_JSON_STRUCTURE = [
        'id', 'tank' => ['id', 'name', 'fuel_type'], 'fleet_vehicle' => ['id', 'plate', 'brand', 'model'],
        'driver' => ['id', 'name'], 'gallons', 'odometer', 'distance', 'km_per_gallon', 'meter_start', 'meter_end',
        'unit_cost', 'total', 'source', 'source_label', 'external_ref', 'dispatched_by' => ['id', 'name'],
        'dispatched_at', 'is_voided', 'voidable', 'voided_at', 'voided_by', 'void_reason', 'created_at',
    ];

    private User $admin;

    private FuelTank $tank;

    private FleetVehicle $vehicle;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workshop.timezone' => 'America/El_Salvador', 'fuel.efficiency_tolerance' => 20, 'fuel.max_distance' => 1500]);
        $this->admin = $this->actingAsRole(Role::Admin);
        $this->tank = FuelTank::factory()->create(['name' => 'Tanque diésel', 'capacity' => '2000']);
        $this->app->make(FuelStockService::class)->registerEntry($this->tank->id, '1000', '3.8', null, null, $this->admin->id);
        $this->vehicle = FleetVehicle::factory()->create([
            'plate' => 'P123456',
            'odometer' => 50000,
            'provider_tank_capacity' => '21.100',
            'expected_km_per_gallon' => '30.00',
        ]);
        $this->driver = Driver::factory()->create(['name' => 'Ana López']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function actingAsRole(Role $role): User
    {
        $user = User::factory()->role($role)->create();
        Sanctum::actingAs($user);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function body(array $overrides = []): array
    {
        return [
            'fuel_tank_id' => $this->tank->id,
            'fleet_vehicle_id' => $this->vehicle->id,
            'driver_id' => $this->driver->id,
            'gallons' => '15.5',
            'odometer' => 50000,
            ...$overrides,
        ];
    }

    private function createDispatch(array $overrides = []): int
    {
        return $this->postJson('/api/fuel/dispatches', $this->body($overrides))->assertCreated()->json('data.id');
    }

    // --- POST /api/fuel/dispatches ------------------------------------------

    public function test_store_responds_201_with_the_dispatch_and_no_warnings(): void
    {
        $this->postJson('/api/fuel/dispatches', $this->body(['meter_start' => '100', 'meter_end' => '115.5']))
            ->assertCreated()
            ->assertJsonStructure(['data' => self::DISPATCH_JSON_STRUCTURE, 'warnings'])
            ->assertJsonPath('warnings', [])
            ->assertJsonPath('data.tank.name', 'Tanque diésel')
            ->assertJsonPath('data.fleet_vehicle.plate', 'P123456')
            ->assertJsonPath('data.driver.name', 'Ana López')
            ->assertJsonPath('data.gallons', '15.500')
            ->assertJsonPath('data.unit_cost', '3.8000')
            ->assertJsonPath('data.total', '58.9000')
            ->assertJsonPath('data.meter_start', '100.000')
            ->assertJsonPath('data.meter_end', '115.500')
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.source_label', 'Manual')
            ->assertJsonPath('data.dispatched_by.id', $this->admin->id)
            ->assertJsonPath('data.is_voided', false)
            ->assertJsonPath('data.voidable', true);

        $this->assertSame('984.500', $this->tank->fresh()->stock);
    }

    public function test_store_warns_about_an_abnormal_efficiency_and_saves_anyway(): void
    {
        $this->createDispatch();

        $this->postJson('/api/fuel/dispatches', $this->body(['odometer' => 50300, 'gallons' => '15']))
            ->assertCreated()
            ->assertJsonPath('data.distance', 300)
            ->assertJsonPath('data.km_per_gallon', '20.00')
            ->assertJsonPath('warnings.0.code', 'EFFICIENCY_OUT_OF_RANGE')
            ->assertJsonPath('warnings.0.min', '24.00')
            ->assertJsonPath('warnings.0.max', '36.00');

        $this->assertSame(2, FuelDispatch::query()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function invalidDispatches(): array
    {
        return [
            'sin tanque' => [['fuel_tank_id' => null], 'fuel_tank_id', 'El campo tanque es obligatorio.'],
            'tanque inexistente' => [['fuel_tank_id' => 999999], 'fuel_tank_id', 'El tanque seleccionado no existe.'],
            'vehículo inexistente' => [['fleet_vehicle_id' => 999999], 'fleet_vehicle_id', 'El vehículo seleccionado no existe.'],
            'sin conductor' => [['driver_id' => null], 'driver_id', 'El campo conductor es obligatorio.'],
            'galones en cero' => [['gallons' => 0], 'gallons', 'Los galones deben ser más que 0.'],
            'galones con 4 decimales' => [['gallons' => '10.0001'], 'gallons', 'Los galones pueden tener como máximo 3 decimales.'],
            'kilometraje con decimales' => [['odometer' => 50000.5], 'odometer', 'El campo kilometraje debe ser un número entero.'],
            'kilometraje sobre el tope' => [['odometer' => 10000000], 'odometer', 'El campo kilometraje no puede ser mayor que 9999999.'],
            'solo la lectura inicial' => [['meter_start' => '100'], 'meter_end', 'Envía las dos lecturas del medidor, o ninguna.'],
            'lectura final menor' => [['meter_start' => '100', 'meter_end' => '99.999'], 'meter_end', 'La lectura final del medidor no puede ser menor que la inicial.'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidDispatches')]
    public function test_store_validates_the_dispatch(array $overrides, string $field, string $message): void
    {
        $this->postJson('/api/fuel/dispatches', $this->body($overrides))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', $field)
            ->assertJsonPath('error.details.0.message', $message);
    }

    public function test_store_rejects_more_gallons_than_the_tank_has(): void
    {
        $this->vehicle->forceFill(['provider_tank_capacity' => null])->save();

        $this->postJson('/api/fuel/dispatches', $this->body(['gallons' => '1000.5']))
            ->assertConflict()
            ->assertJsonPath('error.code', 'INSUFFICIENT_FUEL')
            ->assertJsonPath('error.details.0.field', 'gallons')
            ->assertJsonPath('error.details.0.available', '1000.000');
    }

    public function test_store_rejects_a_tank_with_another_fuel(): void
    {
        $regular = FuelTank::factory()->fuel(FuelType::Regular)->create();

        $this->postJson('/api/fuel/dispatches', $this->body(['fuel_tank_id' => $regular->id]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'FUEL_TYPE_MISMATCH')
            ->assertJsonPath('error.details.0.field', 'fuel_tank_id');
    }

    public function test_store_rejects_inactive_vehicles_drivers_and_tanks(): void
    {
        $inactiveVehicle = FleetVehicle::factory()->inactive()->create();
        $inactiveDriver = Driver::factory()->inactive()->create();
        $inactiveTank = FuelTank::factory()->inactive()->create();

        $this->postJson('/api/fuel/dispatches', $this->body(['fleet_vehicle_id' => $inactiveVehicle->id]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'FLEET_VEHICLE_INACTIVE');
        $this->postJson('/api/fuel/dispatches', $this->body(['driver_id' => $inactiveDriver->id]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'DRIVER_INACTIVE');
        $this->postJson('/api/fuel/dispatches', $this->body(['fuel_tank_id' => $inactiveTank->id]))
            ->assertConflict()
            ->assertJsonPath('error.code', 'FUEL_TANK_INACTIVE');
    }

    public function test_store_rejects_an_odometer_below_the_last(): void
    {
        $this->postJson('/api/fuel/dispatches', $this->body(['odometer' => 49000]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'MILEAGE_BELOW_LAST')
            ->assertJsonPath('error.details.0.field', 'odometer')
            ->assertJsonPath('error.details.0.last_odometer', 50000);
    }

    public function test_store_asks_to_confirm_a_mileage_jump(): void
    {
        $this->postJson('/api/fuel/dispatches', $this->body(['odometer' => 505000]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'MILEAGE_JUMP')
            ->assertJsonPath('error.details.0.field', 'odometer')
            ->assertJsonPath('error.details.0.last_odometer', 50000)
            ->assertJsonPath('error.details.0.max_distance', 1500);
        $this->assertSame(0, FuelDispatch::query()->count());

        $this->postJson('/api/fuel/dispatches', $this->body(['odometer' => 505000, 'odometer_confirmed' => true]))
            ->assertCreated()
            ->assertJsonPath('data.odometer', 505000);
    }

    public function test_store_rejects_more_than_the_vehicles_tank(): void
    {
        $this->postJson('/api/fuel/dispatches', $this->body(['gallons' => '25']))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'EXCEEDS_TANK_CAPACITY')
            ->assertJsonPath('error.details.0.capacity', '21.100');
    }

    // --- GET /api/fuel/dispatches -------------------------------------------

    public function test_index_lists_from_newest_and_filters(): void
    {
        $otherVehicle = FleetVehicle::factory()->create(['odometer' => 1000]);
        $otherDriver = Driver::factory()->create();

        // 23:30 del 14 en El Salvador.
        Carbon::setTestNow('2026-12-15 05:30:00');
        $first = $this->createDispatch();
        // 10:00 del 15 en El Salvador.
        Carbon::setTestNow('2026-12-15 16:00:00');
        $second = $this->createDispatch(['fleet_vehicle_id' => $otherVehicle->id, 'driver_id' => $otherDriver->id, 'odometer' => 1000]);
        $third = $this->createDispatch(['odometer' => 50400]);
        $this->postJson("/api/fuel/dispatches/{$third}/void", ['reason' => 'Duplicado'])->assertOk();

        $ids = fn (string $query): array => array_column($this->getJson('/api/fuel/dispatches'.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$third, $second, $first], $ids(''));
        $this->assertSame([$first], $ids('?from=2026-12-14&to=2026-12-14'));
        $this->assertSame([$third, $second], $ids('?from=2026-12-15'));
        $this->assertSame([$second], $ids("?fleet_vehicle_id={$otherVehicle->id}"));
        $this->assertSame([$second], $ids("?driver_id={$otherDriver->id}"));
        $this->assertSame([$third, $second, $first], $ids("?fuel_tank_id={$this->tank->id}"));
        $this->assertSame([$third], $ids('?voided=1'));
        $this->assertSame([$second, $first], $ids('?voided=0'));
    }

    public function test_index_validates_the_dates(): void
    {
        $this->getJson('/api/fuel/dispatches?from=15/12/2026')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.message', 'El campo desde debe ser una fecha AAAA-MM-DD.');

        $this->getJson('/api/fuel/dispatches?from=2026-12-15&to=2026-12-14')
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.message', 'La fecha hasta no puede ser anterior a la fecha desde.');
    }

    // --- GET /api/fuel/dispatches/{id} --------------------------------------

    public function test_show_returns_the_dispatch_and_404_for_an_unknown_one(): void
    {
        $id = $this->createDispatch();

        $this->getJson("/api/fuel/dispatches/{$id}")
            ->assertOk()
            ->assertJsonStructure(['data' => self::DISPATCH_JSON_STRUCTURE])
            ->assertJsonPath('data.id', $id);

        $this->getJson('/api/fuel/dispatches/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FUEL_DISPATCH_NOT_FOUND');
    }

    // --- POST /api/fuel/dispatches/{id}/void --------------------------------

    public function test_void_returns_the_gallons_and_records_who_and_why(): void
    {
        $id = $this->createDispatch();

        $this->postJson("/api/fuel/dispatches/{$id}/void", ['reason' => '  Placa equivocada '])
            ->assertOk()
            ->assertJsonPath('data.is_voided', true)
            ->assertJsonPath('data.voidable', false)
            ->assertJsonPath('data.void_reason', 'Placa equivocada')
            ->assertJsonPath('data.voided_by.id', $this->admin->id);

        $this->assertSame('1000.000', $this->tank->fresh()->stock);
    }

    public function test_void_needs_a_reason(): void
    {
        $id = $this->createDispatch();

        $this->postJson("/api/fuel/dispatches/{$id}/void", ['reason' => '   '])
            ->assertUnprocessable()
            ->assertJsonPath('error.details.0.field', 'reason')
            ->assertJsonPath('error.details.0.message', 'El campo motivo es obligatorio.');
    }

    public function test_void_twice_responds_409(): void
    {
        $id = $this->createDispatch();
        $this->postJson("/api/fuel/dispatches/{$id}/void", ['reason' => 'Duplicado'])->assertOk();

        $this->postJson("/api/fuel/dispatches/{$id}/void", ['reason' => 'Otra vez'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'DISPATCH_VOIDED');
    }

    public function test_void_on_another_day_responds_409(): void
    {
        Carbon::setTestNow('2026-12-15 16:00:00');
        $id = $this->createDispatch();

        Carbon::setTestNow('2026-12-16 06:00:01');
        $this->getJson("/api/fuel/dispatches/{$id}")->assertJsonPath('data.voidable', false);
        $this->postJson("/api/fuel/dispatches/{$id}/void", ['reason' => 'Tarde'])
            ->assertConflict()
            ->assertJsonPath('error.code', 'VOID_WINDOW_CLOSED');
    }

    public function test_void_responds_404_for_an_unknown_dispatch(): void
    {
        $this->postJson('/api/fuel/dispatches/999999/void', ['reason' => 'Duplicado'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'FUEL_DISPATCH_NOT_FOUND');
    }

    // --- Permisos -----------------------------------------------------------

    /**
     * @return array<string, array{Role, bool, bool}>
     */
    public static function roles(): array
    {
        return [
            'administrador' => [Role::Admin, true, true],
            'recepción' => [Role::Reception, false, false],
            'mecánico' => [Role::Mechanic, false, false],
            'encargado de inventario' => [Role::InventoryManager, false, false],
            'despachador' => [Role::FuelDispatcher, true, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_fuel_dispatch_dispatches(Role $role, bool $dispatches, bool $voids): void
    {
        $this->actingAsRole($role);

        $response = $this->postJson('/api/fuel/dispatches', $this->body());

        if ($dispatches) {
            $response->assertCreated();
        } else {
            $response->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            $this->assertSame(0, FuelDispatch::query()->count());
        }
    }

    #[DataProvider('roles')]
    public function test_only_fuel_manage_voids(Role $role, bool $dispatches, bool $voids): void
    {
        $id = $this->createDispatch();
        $this->actingAsRole($role);

        $response = $this->postJson("/api/fuel/dispatches/{$id}/void", ['reason' => 'Duplicado']);

        if ($voids) {
            $response->assertOk();
        } else {
            $response->assertForbidden()->assertJsonPath('error.code', 'FORBIDDEN');
            $this->assertFalse(FuelDispatch::query()->find($id)->isVoided());
        }
    }

    #[DataProvider('roles')]
    public function test_only_fuel_view_reads_the_dispatches(Role $role, bool $dispatches, bool $voids): void
    {
        $id = $this->createDispatch();
        $this->actingAsRole($role);

        $status = in_array($role, [Role::Admin, Role::InventoryManager, Role::FuelDispatcher], true) ? 200 : 403;

        $this->getJson('/api/fuel/dispatches')->assertStatus($status);
        $this->getJson("/api/fuel/dispatches/{$id}")->assertStatus($status);
    }

    #[DataProvider('roles')]
    public function test_only_fuel_costs_sees_the_money_of_a_dispatch(Role $role, bool $dispatches, bool $voids): void
    {
        $id = $this->createDispatch();
        $this->actingAsRole($role);
        if (in_array($role, [Role::Reception, Role::Mechanic], true)) {
            $this->getJson("/api/fuel/dispatches/{$id}")->assertForbidden();

            return;
        }

        $sees = in_array($role, [Role::Admin, Role::InventoryManager], true);
        $detail = $this->getJson("/api/fuel/dispatches/{$id}")->assertOk()->json('data');
        $listed = $this->getJson('/api/fuel/dispatches')->assertOk()->json('data.0');

        foreach ([$detail, $listed] as $dispatch) {
            $this->assertSame($sees, $dispatch['unit_cost'] !== null);
            $this->assertSame($sees, $dispatch['total'] !== null);
        }
    }

    public function test_the_dispatcher_does_not_get_the_cost_of_a_new_dispatch(): void
    {
        $this->actingAsRole(Role::FuelDispatcher);

        $this->postJson('/api/fuel/dispatches', $this->body())
            ->assertCreated()
            ->assertJsonPath('data.unit_cost', null)
            ->assertJsonPath('data.total', null);
    }

    public function test_the_dispatches_require_a_session(): void
    {
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/fuel/dispatches')->assertUnauthorized();
    }
}
