<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Fuel\Enums\FuelMovementType;
use App\Modules\Fuel\Enums\FuelType;
use App\Modules\Fuel\Exceptions\DispatchVoidedException;
use App\Modules\Fuel\Exceptions\DriverInactiveException;
use App\Modules\Fuel\Exceptions\ExceedsTankCapacityException;
use App\Modules\Fuel\Exceptions\FleetVehicleInactiveException;
use App\Modules\Fuel\Exceptions\FuelTankInactiveException;
use App\Modules\Fuel\Exceptions\FuelTypeMismatchException;
use App\Modules\Fuel\Exceptions\InsufficientFuelException;
use App\Modules\Fuel\Exceptions\MileageBelowLastException;
use App\Modules\Fuel\Exceptions\MileageJumpException;
use App\Modules\Fuel\Exceptions\TankOverCapacityException;
use App\Modules\Fuel\Exceptions\VoidWindowClosedException;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelDispatch;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelDispatchService;
use App\Modules\Fuel\Services\FuelStockService;
use App\Modules\Fuel\Support\DispatchResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

/**
 * Reglas de los despachos y de su anulación (Issue #71).
 */
class FuelDispatchServiceTest extends TestCase
{
    use RefreshDatabase;

    private FuelDispatchService $dispatches;

    private FuelStockService $stock;

    private int $userId;

    private FuelTank $tank;

    private FleetVehicle $vehicle;

    private Driver $driver;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workshop.timezone' => 'America/El_Salvador', 'fuel.efficiency_tolerance' => 20, 'fuel.max_distance' => 1500]);
        $this->dispatches = $this->app->make(FuelDispatchService::class);
        $this->stock = $this->app->make(FuelStockService::class);
        $this->userId = User::factory()->create()->id;
        $this->tank = FuelTank::factory()->create(['capacity' => '2000.000']);
        $this->stock->registerEntry($this->tank->id, '1000', '3.8', null, null, $this->userId);
        $this->vehicle = FleetVehicle::factory()->create([
            'plate' => 'P123456',
            'odometer' => 50000,
            'provider_tank_capacity' => '21.100',
            'expected_km_per_gallon' => '30.00',
        ]);
        $this->driver = Driver::factory()->create(['name' => 'Ana López']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function dispatch(array $overrides = []): DispatchResult
    {
        return $this->dispatches->dispatch([
            'fuel_tank_id' => $this->tank->id,
            'fleet_vehicle_id' => $this->vehicle->id,
            'driver_id' => $this->driver->id,
            'gallons' => '15.5',
            'odometer' => 50000,
            ...$overrides,
        ], $this->userId);
    }

    public function test_a_dispatch_takes_the_gallons_at_the_average_cost(): void
    {
        $result = $this->dispatch(['meter_start' => '10500.25', 'meter_end' => '10515.75']);
        $dispatch = $result->dispatch;

        $this->assertSame([], $result->warnings);
        $this->assertSame('15.500', $dispatch->gallons);
        $this->assertSame('3.8000', $dispatch->unit_cost);
        $this->assertSame('58.9000', $dispatch->total);
        $this->assertSame(50000, $dispatch->odometer);
        $this->assertNull($dispatch->distance);
        $this->assertNull($dispatch->km_per_gallon);
        $this->assertSame('10500.250', $dispatch->meter_start);
        $this->assertSame('10515.750', $dispatch->meter_end);
        $this->assertSame($this->userId, $dispatch->dispatched_by);
        $this->assertFalse($dispatch->isVoided());

        $movement = $dispatch->movements()->sole();
        $this->assertSame(FuelMovementType::Dispatch, $movement->type);
        $this->assertSame('-15.500', $movement->quantity);
        $this->assertSame('3.8000', $movement->unit_cost);
        $this->assertSame('-58.9000', $movement->total);
        $this->assertSame('984.500', $movement->stock_after);

        $this->tank->refresh();
        $this->assertSame('984.500', $this->tank->stock);
        $this->assertSame('3.8000', $this->tank->average_cost);
    }

    public function test_the_total_keeps_4_decimals(): void
    {
        $tank = FuelTank::factory()->create();
        $this->stock->registerEntry($tank->id, '100', '3', null, null, $this->userId);
        $this->stock->registerEntry($tank->id, '200', '4', null, null, $this->userId);

        $dispatch = $this->dispatch(['fuel_tank_id' => $tank->id, 'gallons' => '12.345'])->dispatch;

        // 12.345 × 3.6667 = 45.2654115
        $this->assertSame('3.6667', $dispatch->unit_cost);
        $this->assertSame('45.2654', $dispatch->total);
    }

    public function test_the_efficiency_comes_from_the_previous_dispatch(): void
    {
        $this->dispatch(['odometer' => 50000]);

        $result = $this->dispatch(['odometer' => 50450, 'gallons' => '15']);

        $this->assertSame(450, $result->dispatch->distance);
        $this->assertSame('30.00', $result->dispatch->km_per_gallon);
        $this->assertSame([], $result->warnings);
    }

    public function test_an_efficiency_below_the_range_is_saved_with_a_warning(): void
    {
        $this->dispatch(['odometer' => 50000]);

        $result = $this->dispatch(['odometer' => 50300, 'gallons' => '15']);

        $this->assertTrue($result->dispatch->exists);
        $this->assertSame('20.00', $result->dispatch->km_per_gallon);
        $this->assertSame([[
            'code' => 'EFFICIENCY_OUT_OF_RANGE',
            'message' => 'El rendimiento de 20 km/gal está fuera del rango esperado para el vehículo P123456: de 24 a 36 km/gal (±20 % de 30). El despacho se guardó igual.',
            'km_per_gallon' => '20.00',
            'expected' => '30.00',
            'min' => '24.00',
            'max' => '36.00',
        ]], $result->warnings);
    }

    public function test_an_efficiency_above_the_range_is_also_warned(): void
    {
        $this->dispatch(['odometer' => 50000]);

        $result = $this->dispatch(['odometer' => 50600, 'gallons' => '15']);

        $this->assertSame('40.00', $result->dispatch->km_per_gallon);
        $this->assertSame('EFFICIENCY_OUT_OF_RANGE', $result->warnings[0]['code']);
    }

    public function test_the_edges_of_the_range_are_normal(): void
    {
        $this->dispatch(['odometer' => 50000]);

        $this->assertSame([], $this->dispatch(['odometer' => 50360, 'gallons' => '15'])->warnings);
        $this->assertSame([], $this->dispatch(['odometer' => 50900, 'gallons' => '15'])->warnings);
    }

    public function test_the_tolerance_comes_from_the_configuration(): void
    {
        config(['fuel.efficiency_tolerance' => 50]);
        $this->dispatch(['odometer' => 50000]);

        $this->assertSame([], $this->dispatch(['odometer' => 50300, 'gallons' => '15'])->warnings);
    }

    public function test_without_an_expected_efficiency_there_is_no_warning(): void
    {
        $this->vehicle->update(['expected_km_per_gallon' => null]);
        $this->dispatch(['odometer' => 50000]);

        $result = $this->dispatch(['odometer' => 50010, 'gallons' => '15']);

        $this->assertSame('0.67', $result->dispatch->km_per_gallon);
        $this->assertSame([], $result->warnings);
    }

    public function test_a_dispatch_cannot_leave_the_tank_negative(): void
    {
        $this->vehicle->forceFill(['provider_tank_capacity' => null])->save();

        try {
            $this->dispatch(['gallons' => '1000.001']);
            $this->fail('Se esperaba que no alcanzara el combustible.');
        } catch (InsufficientFuelException $e) {
            $this->assertSame('No alcanza el combustible del tanque «'.$this->tank->name.'»: hay 1000 galones y se piden 1000.001.', $e->getMessage());
            $this->assertSame('1000.000', $e->details()[0]['available']);
        }

        $this->assertSame(0, FuelDispatch::query()->count());
        $this->assertSame('1000.000', $this->tank->fresh()->stock);

        $this->dispatch(['gallons' => '1000']);
        $this->assertSame('0.000', $this->tank->fresh()->stock);
    }

    public function test_the_tank_fuel_must_be_the_vehicles(): void
    {
        $this->vehicle->forceFill(['fuel_type' => FuelType::Regular])->save();

        $this->expectException(FuelTypeMismatchException::class);
        $this->expectExceptionMessage('El tanque «'.$this->tank->name.'» tiene diésel y el vehículo P123456 usa regular.');
        $this->dispatch();
    }

    public function test_an_inactive_vehicle_is_rejected(): void
    {
        $this->vehicle->forceFill(['is_active' => false])->save();

        $this->expectException(FleetVehicleInactiveException::class);
        $this->dispatch();
    }

    public function test_an_inactive_driver_is_rejected(): void
    {
        $this->driver->forceFill(['is_active' => false])->save();

        $this->expectException(DriverInactiveException::class);
        $this->dispatch();
    }

    public function test_an_inactive_tank_is_rejected(): void
    {
        $this->tank->update(['is_active' => false]);

        $this->expectException(FuelTankInactiveException::class);
        $this->dispatch();
    }

    public function test_the_first_dispatch_cannot_go_below_the_providers_odometer(): void
    {
        try {
            $this->dispatch(['odometer' => 49999]);
            $this->fail('Se esperaba que el kilometraje fuera menor que el del proveedor.');
        } catch (MileageBelowLastException $e) {
            $this->assertSame(50000, $e->details()[0]['last_odometer']);
            $this->assertSame('El kilometraje no puede ser menor que el último registrado del vehículo P123456: 50,000 km.', $e->getMessage());
        }

        $this->assertSame(50000, $this->dispatch(['odometer' => 50000])->dispatch->odometer);
    }

    public function test_the_odometer_cannot_go_below_the_last_dispatch(): void
    {
        $this->dispatch(['odometer' => 50500]);

        $this->expectException(MileageBelowLastException::class);
        $this->dispatch(['odometer' => 50499]);
    }

    public function test_a_mileage_jump_is_not_saved_and_does_not_block_the_vehicle(): void
    {
        try {
            $this->dispatch(['odometer' => 505000]);
            $this->fail('Se esperaba que el kilometraje pidiera confirmación.');
        } catch (MileageJumpException $e) {
            $this->assertSame(
                'El kilometraje sube 455,000 km desde el último registrado del vehículo P123456: 50,000 km. Revísalo; si es correcto, confírmalo.',
                $e->getMessage(),
            );
        }

        $this->assertSame(0, FuelDispatch::query()->count());
        $this->assertSame('1000.000', $this->tank->fresh()->stock);
        $this->travel(1)->days();
        $this->assertSame(50500, $this->dispatch(['odometer' => 50500])->dispatch->odometer);
    }

    public function test_the_jump_is_measured_from_the_last_dispatch_and_the_limit_is_normal(): void
    {
        $this->dispatch(['odometer' => 51500]);
        $this->assertSame(1500, $this->dispatch(['odometer' => 53000])->dispatch->distance);

        $this->expectException(MileageJumpException::class);
        $this->dispatch(['odometer' => 54501]);
    }

    public function test_a_confirmed_mileage_jump_is_saved(): void
    {
        $this->dispatch();

        $result = $this->dispatch(['odometer' => 60000, 'odometer_confirmed' => true]);

        $this->assertSame(10000, $result->dispatch->distance);
    }

    public function test_confirming_does_not_allow_a_lower_mileage(): void
    {
        $this->expectException(MileageBelowLastException::class);
        $this->dispatch(['odometer' => 49999, 'odometer_confirmed' => true]);
    }

    public function test_without_a_known_mileage_there_is_no_jump(): void
    {
        $this->vehicle->forceFill(['odometer' => null])->save();

        $this->assertSame(505000, $this->dispatch(['odometer' => 505000])->dispatch->odometer);
    }

    public function test_a_voided_dispatch_does_not_count_as_the_last(): void
    {
        $wrong = $this->dispatch(['odometer' => 55000, 'odometer_confirmed' => true])->dispatch;
        $this->dispatches->void($wrong->id, 'Kilometraje mal capturado', $this->userId);

        $result = $this->dispatch(['odometer' => 50400]);

        $this->assertSame(50400, $result->dispatch->odometer);
        $this->assertNull($result->dispatch->distance);
    }

    public function test_the_gallons_must_fit_in_the_vehicles_tank(): void
    {
        try {
            $this->dispatch(['gallons' => '21.101']);
            $this->fail('Se esperaba que no cupiera en el tanque del vehículo.');
        } catch (ExceedsTankCapacityException $e) {
            $this->assertSame('21.100', $e->details()[0]['capacity']);
        }

        $this->dispatch(['gallons' => '21.1']);
    }

    public function test_the_local_tank_capacity_is_used_when_the_provider_has_none(): void
    {
        $this->vehicle->forceFill(['provider_tank_capacity' => null, 'local_tank_capacity' => '18.000'])->save();

        $this->expectException(ExceedsTankCapacityException::class);
        $this->dispatch(['gallons' => '18.001']);
    }

    public function test_voiding_returns_exactly_the_gallons(): void
    {
        $dispatch = $this->dispatch(['gallons' => '15.5'])->dispatch;

        $voided = $this->dispatches->void($dispatch->id, 'Placa equivocada', $this->userId);

        $this->assertTrue($voided->isVoided());
        $this->assertSame('Placa equivocada', $voided->void_reason);
        $this->assertSame($this->userId, $voided->voided_by);
        $movement = $dispatch->movements()->where('type', FuelMovementType::Void)->sole();
        $this->assertSame('15.500', $movement->quantity);
        $this->assertSame('3.8000', $movement->unit_cost);
        $this->assertSame('58.9000', $movement->total);
        $this->assertSame('1000.000', $this->tank->fresh()->stock);
        $this->assertSame('3.8000', $this->tank->fresh()->average_cost);
    }

    public function test_voiding_after_a_new_entry_recalculates_the_average(): void
    {
        $dispatch = $this->dispatch(['gallons' => '20'])->dispatch;
        $this->stock->registerEntry($this->tank->id, '20', '4.8', null, null, $this->userId);
        // (980 × 3.8 + 20 × 4.8) / 1000 = 3.82
        $this->assertSame('3.8200', $this->tank->fresh()->average_cost);

        $this->dispatches->void($dispatch->id, 'Duplicado', $this->userId);

        // (1000 × 3.82 + 20 × 3.8) / 1020 = 3.8196…
        $this->assertSame('1020.000', $this->tank->fresh()->stock);
        $this->assertSame('3.8196', $this->tank->fresh()->average_cost);
    }

    public function test_a_dispatch_is_voided_only_once(): void
    {
        $dispatch = $this->dispatch()->dispatch;
        $this->dispatches->void($dispatch->id, 'Duplicado', $this->userId);

        try {
            $this->dispatches->void($dispatch->id, 'Otra vez', $this->userId);
            $this->fail('Se esperaba que no se pudiera anular dos veces.');
        } catch (DispatchVoidedException) {
        }

        $this->assertSame('1000.000', $this->tank->fresh()->stock);
        $this->assertSame(2, $dispatch->movements()->count());
    }

    public function test_the_void_window_follows_the_workshop_day_not_utc(): void
    {
        // 23:30 del 14 en El Salvador (UTC−6) son las 05:30 del 15 en UTC.
        Carbon::setTestNow('2026-12-15 05:30:00');
        $late = $this->dispatch()->dispatch;

        // 00:30 del 15 en El Salvador: mismo día UTC, otro día del taller.
        Carbon::setTestNow('2026-12-15 06:30:00');
        try {
            $this->dispatches->void($late->id, 'Tarde', $this->userId);
            $this->fail('Se esperaba que la anulación ya no se permitiera.');
        } catch (VoidWindowClosedException $e) {
            $this->assertSame('El despacho #'.$late->id.' es del 14/12/2026: solo se puede anular el mismo día.', $e->getMessage());
        }

        // 01:00 del 15 y 23:00 del 15 en El Salvador: otro día UTC, mismo día del taller.
        Carbon::setTestNow('2026-12-15 07:00:00');
        $early = $this->dispatch(['odometer' => 50100])->dispatch;
        Carbon::setTestNow('2026-12-16 05:00:00');
        $this->assertTrue($this->dispatches->void($early->id, 'A tiempo', $this->userId)->isVoided());

        Carbon::setTestNow();
    }

    public function test_a_void_that_no_longer_fits_in_the_tank_is_rejected(): void
    {
        $dispatch = $this->dispatch(['gallons' => '15'])->dispatch;
        $this->stock->registerEntry($this->tank->id, '1015', '4', null, null, $this->userId);

        try {
            $this->dispatches->void($dispatch->id, 'Duplicado', $this->userId);
            $this->fail('Se esperaba que los galones ya no cupieran.');
        } catch (TankOverCapacityException $e) {
            $this->assertSame('dispatch', $e->details()[0]['field']);
        }

        $this->assertFalse($dispatch->fresh()->isVoided());
        $this->assertSame('2000.000', $this->tank->fresh()->stock);
    }

    public function test_the_tank_stock_equals_its_movements_after_dispatches_and_voids(): void
    {
        $first = $this->dispatch(['gallons' => '15.123'])->dispatch;
        $this->dispatch(['gallons' => '20.001', 'odometer' => 50400]);
        $this->dispatches->void($first->id, 'Duplicado', $this->userId);
        $this->dispatch(['gallons' => '0.001', 'odometer' => 50401]);

        $this->tank->refresh();
        $this->assertSame('979.998', $this->tank->stock);
        $this->assertSame($this->tank->stock, bcadd((string) $this->tank->movements()->sum('quantity'), '0', 3));
    }

    public function test_a_dispatch_cannot_be_edited_or_deleted(): void
    {
        $dispatch = $this->dispatch()->dispatch;

        try {
            $dispatch->update(['gallons' => '1']);
            $this->fail('Se esperaba que el despacho no se pudiera editar.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $dispatch->fresh()->delete();
    }
}
