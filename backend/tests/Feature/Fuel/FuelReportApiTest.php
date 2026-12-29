<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Auth\Enums\Role;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Models\Driver;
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
 * Reportes de combustible (Issue #75). La zona del taller es UTC-6: un día
 * empieza a las 06:00 UTC.
 */
class FuelReportApiTest extends TestCase
{
    use RefreshDatabase;

    private const DECEMBER_10 = '?from=2026-12-10&to=2026-12-10';

    private User $admin;

    private FuelTank $tank;

    private FleetVehicle $vehicle;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workshop.timezone' => 'America/El_Salvador', 'fuel.efficiency_tolerance' => 20, 'csv.separator' => ';']);
        $this->admin = User::factory()->role(Role::Admin)->create();
        Sanctum::actingAs($this->admin);
        $this->tank = FuelTank::factory()->create(['name' => 'Tanque diésel', 'capacity' => '2000']);
        $this->vehicle = $this->vehicle('P100001');
        $this->driver = Driver::factory()->create(['name' => 'Ana López', 'license_number' => 'LIC-1']);

        $this->at('2026-12-01 12:00');
        $this->entry('1000', '3.8');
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

    private function vehicle(string $plate, ?string $expected = '30.00', FuelType $type = FuelType::Diesel): FleetVehicle
    {
        return FleetVehicle::factory()->fuel($type)->create([
            'plate' => $plate, 'odometer' => 1000, 'provider_tank_capacity' => '100', 'expected_km_per_gallon' => $expected,
        ]);
    }

    private function entry(string $gallons, string $cost, ?FuelTank $tank = null): void
    {
        $this->app->make(FuelStockService::class)->registerEntry(($tank ?? $this->tank)->id, $gallons, $cost, null, null, $this->admin->id);
    }

    private function dispatchFuel(string $gallons, int $odometer, ?FleetVehicle $vehicle = null, ?Driver $driver = null, ?FuelTank $tank = null): int
    {
        return $this->app->make(FuelDispatchService::class)->dispatch([
            'fuel_tank_id' => ($tank ?? $this->tank)->id,
            'fleet_vehicle_id' => ($vehicle ?? $this->vehicle)->id,
            'driver_id' => ($driver ?? $this->driver)->id,
            'gallons' => $gallons,
            'odometer' => $odometer,
            'odometer_confirmed' => true,
        ], $this->admin->id)->dispatch->id;
    }

    private function void(int $dispatchId): void
    {
        $this->app->make(FuelDispatchService::class)->void($dispatchId, 'Error de captura', $this->admin->id);
    }

    // --- Consumo ------------------------------------------------------------

    public function test_consumption_groups_by_vehicle_with_exact_totals(): void
    {
        $other = $this->vehicle('P200002');
        $this->at('2026-12-10 09:00');
        // 0.333 × 3.8 = 1.2654: tres veces, 3.7962 (0.999 × 3.8, igual aquí, pero sin recalcular).
        foreach ([1000, 1010, 1020] as $odometer) {
            $this->dispatchFuel('0.333', $odometer);
        }
        $this->dispatchFuel('10', 1000, $other);

        $this->getJson('/api/fuel/reports/consumption'.self::DECEMBER_10)
            ->assertOk()
            ->assertJsonPath('data.group_by', 'vehicle')
            ->assertJsonPath('data.from', '2026-12-10')
            ->assertJsonPath('data.to', '2026-12-10')
            ->assertJsonCount(2, 'data.rows')
            ->assertJsonPath('data.rows.0.vehicle.plate', 'P200002')
            ->assertJsonPath('data.rows.0.total', '38.0000')
            ->assertJsonPath('data.rows.1.vehicle.plate', 'P100001')
            ->assertJsonPath('data.rows.1.dispatches', 3)
            ->assertJsonPath('data.rows.1.gallons', '0.999')
            ->assertJsonPath('data.rows.1.total', '3.7962')
            ->assertJsonPath('data.totals', ['dispatches' => 4, 'gallons' => '10.999', 'total' => '41.7962']);
    }

    public function test_consumption_adds_the_saved_totals_instead_of_rounding_again(): void
    {
        $tank = FuelTank::factory()->create();
        $this->entry('100', '0.05', $tank);
        $this->at('2026-12-10 09:00');
        // 0.001 × 0.05 = 0.00005, que se guardó como 0.0001. Juntos darían 0.0001.
        $this->dispatchFuel('0.001', 1000, tank: $tank);
        $this->dispatchFuel('0.001', 1001, tank: $tank);

        $this->getJson('/api/fuel/reports/consumption'.self::DECEMBER_10)
            ->assertOk()
            ->assertJsonPath('data.rows.0.total', '0.0002')
            ->assertJsonPath('data.totals.total', '0.0002');
    }

    public function test_consumption_groups_by_driver(): void
    {
        $other = Driver::factory()->create(['name' => 'Beto Cruz']);
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('5', 1000);
        $this->dispatchFuel('5', 1100);
        $this->dispatchFuel('3', 1200, driver: $other);

        $this->getJson('/api/fuel/reports/consumption'.self::DECEMBER_10.'&group_by=driver')
            ->assertOk()
            ->assertJsonPath('data.group_by', 'driver')
            ->assertJsonPath('data.rows.0.driver', ['id' => $this->driver->id, 'name' => 'Ana López', 'license_number' => 'LIC-1'])
            ->assertJsonPath('data.rows.0.gallons', '10.000')
            ->assertJsonPath('data.rows.1.driver.name', 'Beto Cruz')
            ->assertJsonPath('data.rows.1.dispatches', 1);
    }

    public function test_the_period_uses_whole_workshop_days(): void
    {
        foreach ([['2026-12-09 23:59:59', '1'], ['2026-12-10 00:00:00', '2'], ['2026-12-10 23:59:59', '4'], ['2026-12-11 00:00:00', '8']] as $i => [$time, $gallons]) {
            $this->at($time);
            $this->dispatchFuel($gallons, 1000 + $i);
        }

        $this->getJson('/api/fuel/reports/consumption'.self::DECEMBER_10)->assertJsonPath('data.totals.gallons', '6.000');
        $this->getJson('/api/fuel/reports/consumption?from=2026-12-09&to=2026-12-11')->assertJsonPath('data.totals.gallons', '15.000');
        $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10)
            ->assertJsonPath('data.rows.0.distance', 2)
            ->assertJsonPath('data.rows.0.gallons', '6.000');
        $this->getJson('/api/fuel/reports/reconciliation'.self::DECEMBER_10)
            ->assertJsonPath('data.rows.0.opening_stock', '999.000')
            ->assertJsonPath('data.rows.0.dispatches', '6.000')
            ->assertJsonPath('data.rows.0.closing_stock', '993.000')
            ->assertJsonPath('data.rows.0.difference', '0.000');
    }

    public function test_consumption_excludes_voided_dispatches(): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('5', 1000);
        $this->void($this->dispatchFuel('7', 1100));

        $this->getJson('/api/fuel/reports/consumption'.self::DECEMBER_10)
            ->assertJsonPath('data.totals.dispatches', 1)
            ->assertJsonPath('data.totals.gallons', '5.000');
    }

    public function test_reports_without_data_respond_with_empty_rows(): void
    {
        $period = '?from=2026-11-01&to=2026-11-30';

        $this->getJson('/api/fuel/reports/consumption'.$period)->assertOk()->assertJsonPath('data.rows', [])
            ->assertJsonPath('data.totals', ['dispatches' => 0, 'gallons' => '0.000', 'total' => '0.0000']);
        $this->getJson('/api/fuel/reports/efficiency'.$period)->assertOk()->assertJsonPath('data.rows', []);
        $this->getJson('/api/fuel/reports/reconciliation'.$period)->assertOk()->assertJsonPath('data.rows', []);
    }

    // --- Rendimiento --------------------------------------------------------

    public function test_efficiency_measures_from_the_dispatch_before_the_period(): void
    {
        $this->at('2026-12-09 09:00');
        $this->dispatchFuel('50', 1000);
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('10', 1300);
        $this->dispatchFuel('5', 1450);

        $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10)
            ->assertOk()
            ->assertJsonPath('data.tolerance', 20)
            ->assertJsonPath('data.rows.0', [
                'vehicle' => ['id' => $this->vehicle->id, 'plate' => 'P100001', 'brand' => 'Toyota', 'model' => 'Hilux'],
                'dispatches' => 2,
                'distance' => 450,
                'gallons' => '15.000',
                'km_per_gallon' => '30.00',
                'expected' => '30.00',
                'min' => '24.00',
                'max' => '36.00',
                'status' => 'in_range',
                'status_label' => 'En rango',
            ]);
    }

    /**
     * @return array<string, array{int, string, string}>
     */
    public static function efficiencies(): array
    {
        return [
            'borde inferior' => [240, '24.00', 'in_range'],
            'bajo el rango' => [239, '23.90', 'below'],
            'borde superior' => [360, '36.00', 'in_range'],
            'sobre el rango' => [361, '36.10', 'above'],
        ];
    }

    #[DataProvider('efficiencies')]
    public function test_efficiency_marks_what_is_out_of_range(int $distance, string $kmPerGallon, string $status): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('10', 1000);
        $this->dispatchFuel('10', 1000 + $distance);

        $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10)
            ->assertJsonPath('data.rows.0.km_per_gallon', $kmPerGallon)
            ->assertJsonPath('data.rows.0.status', $status);
    }

    public function test_efficiency_can_show_only_what_is_out_of_range(): void
    {
        $low = $this->vehicle('P200002');
        $this->at('2026-12-10 09:00');
        foreach ([[$this->vehicle, 300], [$low, 100]] as [$vehicle, $distance]) {
            $this->dispatchFuel('10', 1000, $vehicle);
            $this->dispatchFuel('10', 1000 + $distance, $vehicle);
        }

        $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10.'&out_of_range=1')
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.rows.0.vehicle.plate', 'P200002');
        $csv = $this->get('/api/fuel/reports/efficiency'.self::DECEMBER_10.'&out_of_range=1&format=csv')->assertOk()->getContent();
        $this->assertStringContainsString('P200002', $csv);
        $this->assertStringNotContainsString('P100001', $csv);
    }

    public function test_efficiency_without_expected_or_without_a_previous_dispatch_is_not_compared(): void
    {
        $withoutExpected = $this->vehicle('P200002', null);
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('10', 1000);
        $this->dispatchFuel('10', 1000, $withoutExpected);
        $this->dispatchFuel('10', 1200, $withoutExpected);

        $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10)
            ->assertJsonPath('data.rows.0.vehicle.plate', 'P100001')
            ->assertJsonPath('data.rows.0.distance', null)
            ->assertJsonPath('data.rows.0.km_per_gallon', null)
            ->assertJsonPath('data.rows.0.status', 'unknown')
            ->assertJsonPath('data.rows.1.km_per_gallon', '20.00')
            ->assertJsonPath('data.rows.1.expected', null)
            ->assertJsonPath('data.rows.1.status', 'unknown');
    }

    public function test_efficiency_keeps_the_kilometers_when_a_middle_dispatch_is_voided(): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('10', 1000);
        $middle = $this->dispatchFuel('10', 1150);
        $this->dispatchFuel('10', 1300);
        $this->void($middle);

        // De 1000 a 1300 con los 10 galones vigentes.
        $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10)
            ->assertJsonPath('data.rows.0.dispatches', 2)
            ->assertJsonPath('data.rows.0.distance', 300)
            ->assertJsonPath('data.rows.0.km_per_gallon', '30.00');
    }

    // --- Conciliación -------------------------------------------------------

    public function test_reconciliation_balances_entries_dispatches_and_adjustments(): void
    {
        $this->at('2026-12-10 08:00');
        $this->entry('200.5', '4');
        $this->dispatchFuel('50.125', 1000);
        $this->void($this->dispatchFuel('30', 1100));
        $this->app->make(FuelStockService::class)->adjust($this->tank->id, '1148.375', 'Medición', $this->admin->id);
        $this->at('2026-12-11 08:00');
        $this->entry('100', '4');

        $this->getJson('/api/fuel/reports/reconciliation'.self::DECEMBER_10)
            ->assertOk()
            ->assertExactJson(['data' => [
                'from' => '2026-12-10',
                'to' => '2026-12-10',
                'rows' => [[
                    'tank' => ['id' => $this->tank->id, 'name' => 'Tanque diésel', 'fuel_type' => 'diesel', 'fuel_type_label' => 'Diésel'],
                    'opening_stock' => '1000.000',
                    'entries' => '200.500',
                    'dispatches' => '50.125',
                    'adjustments' => '-2.000',
                    'closing_stock' => '1148.375',
                    'difference' => '0.000',
                ]],
            ]]);
    }

    public function test_reconciliation_keeps_the_stock_of_a_tank_without_movements_in_the_period(): void
    {
        $this->getJson('/api/fuel/reports/reconciliation'.self::DECEMBER_10)
            ->assertJsonPath('data.rows.0.opening_stock', '1000.000')
            ->assertJsonPath('data.rows.0.entries', '0.000')
            ->assertJsonPath('data.rows.0.dispatches', '0.000')
            ->assertJsonPath('data.rows.0.closing_stock', '1000.000');
    }

    public function test_reconciliation_reveals_a_history_changed_outside_the_app(): void
    {
        $this->at('2026-12-10 08:00');
        $this->entry('100', '4');
        DB::table('fuel_movements')->latest('id')->limit(1)->update(['quantity' => '90']);

        $this->getJson('/api/fuel/reports/reconciliation'.self::DECEMBER_10)->assertJsonPath('data.rows.0.difference', '10.000');
    }

    // --- CSV ----------------------------------------------------------------

    public function test_csv_opens_in_excel_with_bom_separator_and_full_decimals(): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('15.5', 1000);

        $response = $this->get('/api/fuel/reports/consumption'.self::DECEMBER_10.'&format=csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('Content-Disposition', 'attachment; filename="combustible-consumo-por-vehiculo_2026-12-10_2026-12-10.csv"');

        $this->assertSame(
            "\xEF\xBB\xBFPlaca;Marca;Modelo;Despachos;Galones;Costo\r\nP100001;Toyota;Hilux;1;15.500;58.9000\r\n",
            $response->getContent(),
        );
    }

    public function test_csv_by_driver_does_not_let_a_name_run_as_a_formula(): void
    {
        $risky = Driver::factory()->create(['name' => '=1+1;"x"', 'license_number' => null]);
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('1', 1000, driver: $risky);

        $content = $this->get('/api/fuel/reports/consumption'.self::DECEMBER_10.'&group_by=driver&format=csv')->getContent();

        $this->assertStringContainsString("Conductor;Licencia;Despachos;Galones;Costo\r\n\"'=1+1;\"\"x\"\"\";;1;1.000;3.8000\r\n", $content);
    }

    public function test_the_consumption_has_no_cost_without_fuel_costs(): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('15.5', 1000);
        Sanctum::actingAs(User::factory()->role(Role::FuelDispatcher)->create());

        $this->getJson('/api/fuel/reports/consumption'.self::DECEMBER_10)
            ->assertOk()
            ->assertJsonPath('data.rows.0.gallons', '15.500')
            ->assertJsonPath('data.rows.0.total', null)
            ->assertJsonPath('data.totals.total', null);
        $this->assertSame(
            "\xEF\xBB\xBFPlaca;Marca;Modelo;Despachos;Galones\r\nP100001;Toyota;Hilux;1;15.500\r\n",
            $this->get('/api/fuel/reports/consumption'.self::DECEMBER_10.'&format=csv')->getContent(),
        );
    }

    public function test_csv_of_efficiency_and_reconciliation(): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('10', 1000);
        $this->dispatchFuel('10', 1200);
        $this->app->make(FuelStockService::class)->adjust($this->tank->id, '979.5', 'Medición', $this->admin->id);

        $this->assertStringContainsString(
            'P100001;Toyota;Hilux;2;200;10.000;20.00;30.00;24.00;36.00;"Bajo lo esperado"',
            $this->get('/api/fuel/reports/efficiency'.self::DECEMBER_10.'&format=csv')->assertOk()->getContent(),
        );
        // El ajuste negativo queda como número, sin apóstrofo.
        $this->assertStringContainsString(
            '"Tanque diésel";Diésel;1000.000;0.000;20.000;-0.500;979.500;0.000',
            $this->get('/api/fuel/reports/reconciliation'.self::DECEMBER_10.'&format=csv')->assertOk()->getContent(),
        );
    }

    // --- Validación, acceso y consultas -------------------------------------

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidQueries(): array
    {
        return [
            'sin desde' => ['?to=2026-12-10', 'from', 'El campo desde es obligatorio.'],
            'sin hasta' => ['?from=2026-12-10', 'to', 'El campo hasta es obligatorio.'],
            'fecha mal escrita' => ['?from=10/12/2026&to=2026-12-10', 'from', 'El campo desde debe ser una fecha AAAA-MM-DD.'],
            'al revés' => ['?from=2026-12-10&to=2026-12-09', 'to', 'La fecha hasta no puede ser anterior a la fecha desde.'],
            'formato' => [self::DECEMBER_10.'&format=xlsx', 'format', 'El formato debe ser json o csv.'],
            'agrupación' => [self::DECEMBER_10.'&group_by=tank', 'group_by', 'El valor del campo agrupar por no es válido.'],
        ];
    }

    #[DataProvider('invalidQueries')]
    public function test_invalid_queries_respond_422(string $query, string $field, string $message): void
    {
        $this->getJson('/api/fuel/reports/consumption'.$query)
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonFragment(['field' => $field, 'message' => $message]);
    }

    public function test_only_fuel_view_sees_the_reports(): void
    {
        foreach (Role::cases() as $role) {
            Sanctum::actingAs(User::factory()->role($role)->create());
            $this->getJson('/api/fuel/reports/efficiency'.self::DECEMBER_10)
                ->assertStatus(in_array($role, [Role::Reception, Role::Mechanic], true) ? 403 : 200);
        }

        $this->app['auth']->forgetGuards();
        foreach (['consumption', 'efficiency', 'reconciliation'] as $report) {
            $this->getJson("/api/fuel/reports/{$report}".self::DECEMBER_10)->assertUnauthorized();
        }
    }

    public function test_each_report_uses_the_same_number_of_queries_with_more_data(): void
    {
        $this->at('2026-12-10 09:00');
        $this->dispatchFuel('1', 1000);
        $before = $this->countQueries();

        foreach (range(1, 4) as $i) {
            $tank = FuelTank::factory()->create();
            $this->entry('100', '4', $tank);
            $this->dispatchFuel('1', 1000, $this->vehicle("P30000{$i}"), Driver::factory()->create(), $tank);
        }

        $this->assertSame($before, $this->countQueries());
        $this->assertSame(['consumption' => 1, 'efficiency' => 1, 'reconciliation' => 2], $before);
    }

    /**
     * @return array<string, int>
     */
    private function countQueries(): array
    {
        $counts = [];
        foreach (['consumption', 'efficiency', 'reconciliation'] as $report) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/fuel/reports/{$report}".self::DECEMBER_10)->assertOk();
            $counts[$report] = count(DB::getQueryLog());
            DB::disableQueryLog();
        }

        return $counts;
    }
}
