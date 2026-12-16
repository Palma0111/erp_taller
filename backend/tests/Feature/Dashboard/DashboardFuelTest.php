<?php

namespace Tests\Feature\Dashboard;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Fuel\Enums\FleetSyncStatus;
use App\Modules\Fuel\Enums\FleetSyncTrigger;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetSyncRun;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelDispatchService;
use App\Modules\Fuel\Services\FuelStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Combustible en el Panel (Issue #76). La zona del taller es UTC-6: un día
 * empieza a las 06:00 UTC.
 */
class DashboardFuelTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FuelTank $tank;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workshop.timezone' => 'America/El_Salvador', 'fuel.efficiency_tolerance' => 20]);
        $this->admin = User::factory()->role(Role::Admin)->create();
        Sanctum::actingAs($this->admin);
        $this->driver = Driver::factory()->create();

        $this->at('2026-11-15 12:00');
        $this->tank = FuelTank::factory()->create(['capacity' => '5000', 'min_stock' => '100']);
        $this->app->make(FuelStockService::class)->registerEntry($this->tank->id, '4000', '3.8', null, null, $this->admin->id);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Fija el momento actual, escrito en la hora del taller. */
    private function at(string $workshopTime): void
    {
        Carbon::setTestNow(Carbon::parse($workshopTime, 'America/El_Salvador')->utc());
    }

    private function vehicle(?string $expected = '30.00'): FleetVehicle
    {
        return FleetVehicle::factory()->create(['odometer' => 1000, 'provider_tank_capacity' => '100', 'expected_km_per_gallon' => $expected]);
    }

    private function dispatchFuel(FleetVehicle $vehicle, string $gallons, int $odometer): int
    {
        return $this->app->make(FuelDispatchService::class)->dispatch([
            'fuel_tank_id' => $this->tank->id,
            'fleet_vehicle_id' => $vehicle->id,
            'driver_id' => $this->driver->id,
            'gallons' => $gallons,
            'odometer' => $odometer,
        ], $this->admin->id)->dispatch->id;
    }

    private function syncRun(string $workshopTime, FleetSyncStatus $status = FleetSyncStatus::Succeeded): void
    {
        FleetSyncRun::query()->create([
            'trigger' => FleetSyncTrigger::Command,
            'status' => $status,
            'started_at' => Carbon::parse($workshopTime, 'America/El_Salvador')->utc(),
        ]);
    }

    /** @return array<string, mixed> */
    private function fuel(): array
    {
        return $this->getJson('/api/dashboard')->assertOk()->json('data.fuel');
    }

    public function test_without_dispatches_the_month_is_empty(): void
    {
        $this->at('2026-12-15 10:00');

        $this->assertSame([
            'low_stock_tanks' => 0,
            'this_month' => ['from' => '2026-12-01', 'to' => '2026-12-15', 'dispatches' => 0, 'gallons' => '0.000', 'out_of_range_vehicles' => 0],
            'fleet_sync' => ['status' => 'never', 'last_run_at' => null],
        ], $this->fuel());
    }

    public function test_low_stock_tanks_match_the_filtered_list(): void
    {
        FuelTank::factory()->create(['min_stock' => '200']);
        // No cuentan: sin mínimo, desactivado, y el del setUp, sobre su mínimo.
        FuelTank::factory()->create(['min_stock' => '0']);
        FuelTank::factory()->inactive()->create(['min_stock' => '200']);

        $this->assertSame(1, $this->fuel()['low_stock_tanks']);
        $this->getJson('/api/fuel/tanks?low_stock=1')->assertJsonPath('meta.total', 1);
    }

    public function test_the_month_is_cut_in_the_workshop_timezone_and_skips_voided(): void
    {
        $vehicle = $this->vehicle();
        $this->at('2026-11-30 23:59');
        $this->dispatchFuel($vehicle, '50', 1000);
        $this->at('2026-12-01 00:00');
        $this->dispatchFuel($vehicle, '10.125', 1300);
        $this->at('2026-12-31 23:59');
        $this->dispatchFuel($vehicle, '5.250', 1450);
        $this->app->make(FuelDispatchService::class)->void($this->dispatchFuel($vehicle, '30', 1500), 'Error', $this->admin->id);

        $this->assertSame(
            ['from' => '2026-12-01', 'to' => '2026-12-31', 'dispatches' => 2, 'gallons' => '15.375', 'out_of_range_vehicles' => 0],
            $this->fuel()['this_month'],
        );
        $this->getJson('/api/fuel/dispatches?from=2026-12-01&to=2026-12-31&voided=0')->assertJsonPath('meta.total', 2);
    }

    public function test_vehicles_out_of_range_match_the_filtered_report(): void
    {
        $this->at('2026-12-10 09:00');
        // Km recorridos con 10 galones: por debajo, por encima, en rango y sin esperado.
        foreach ([[100, '30.00'], [500, '30.00'], [300, '30.00'], [100, null]] as [$distance, $expected]) {
            $vehicle = $this->vehicle($expected);
            $this->dispatchFuel($vehicle, '10', 1000);
            $this->dispatchFuel($vehicle, '10', 1000 + $distance);
        }

        $this->assertSame(2, $this->fuel()['this_month']['out_of_range_vehicles']);
        $this->getJson('/api/fuel/reports/efficiency?from=2026-12-01&to=2026-12-10&out_of_range=1')->assertJsonCount(2, 'data.rows');
    }

    /**
     * @return array<string, array{list<array{string, FleetSyncStatus}>, string}>
     */
    public static function syncs(): array
    {
        return [
            'reciente' => [[['2026-12-15 09:00', FleetSyncStatus::Succeeded]], 'ok'],
            'justo 3 horas' => [[['2026-12-15 07:00', FleetSyncStatus::Succeeded]], 'ok'],
            'más de 3 horas' => [[['2026-12-15 06:59', FleetSyncStatus::Succeeded]], 'stale'],
            'la última falló' => [[['2026-12-15 08:00', FleetSyncStatus::Succeeded], ['2026-12-15 09:00', FleetSyncStatus::Failed]], 'failed'],
            'falló y se recuperó' => [[['2026-12-15 08:00', FleetSyncStatus::Failed], ['2026-12-15 09:00', FleetSyncStatus::Succeeded]], 'ok'],
            'en curso tras una fallida' => [[['2026-12-15 09:00', FleetSyncStatus::Failed], ['2026-12-15 10:00', FleetSyncStatus::Running]], 'failed'],
            'solo una en curso' => [[['2026-12-15 10:00', FleetSyncStatus::Running]], 'never'],
        ];
    }

    /**
     * @param  list<array{string, FleetSyncStatus}>  $runs
     */
    #[DataProvider('syncs')]
    public function test_fleet_sync_health(array $runs, string $expected): void
    {
        $this->at('2026-12-15 10:00');
        foreach ($runs as [$time, $status]) {
            $this->syncRun($time, $status);
        }

        $this->assertSame($expected, $this->fuel()['fleet_sync']['status']);
    }

    public function test_fleet_sync_tells_when_the_last_one_started(): void
    {
        $this->at('2026-12-15 10:00');
        $this->syncRun('2026-12-15 04:30');

        $this->assertSame('2026-12-15T10:30:00+00:00', $this->fuel()['fleet_sync']['last_run_at']);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_fuel_data(): void
    {
        $this->at('2026-12-10 09:00');

        $this->assertSame($this->countQueries(1), $this->countQueries(8));
    }

    private function countQueries(int $vehicles): int
    {
        for ($i = 0; $i < $vehicles; $i++) {
            $vehicle = $this->vehicle();
            $this->dispatchFuel($vehicle, '1', 1000);
            $this->dispatchFuel($vehicle, '1', 1100);
            FuelTank::factory()->create();
            $this->syncRun('2026-12-10 08:00');
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->fuel();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
