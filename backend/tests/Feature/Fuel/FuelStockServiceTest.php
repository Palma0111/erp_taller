<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Fuel\Enums\FuelMovementType;
use App\Modules\Fuel\Exceptions\FuelTankInactiveException;
use App\Modules\Fuel\Exceptions\FuelTankNotFoundException;
use App\Modules\Fuel\Exceptions\TankOverCapacityException;
use App\Modules\Fuel\Models\FuelMovement;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelStockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

/**
 * Reglas de existencia y costo de los tanques (Issue #70).
 */
class FuelStockServiceTest extends TestCase
{
    use RefreshDatabase;

    private FuelStockService $stock;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = $this->app->make(FuelStockService::class);
        $this->userId = User::factory()->create()->id;
    }

    private function entry(FuelTank $tank, string $gallons, string $cost): FuelMovement
    {
        return $this->stock->registerEntry($tank->id, $gallons, $cost, null, null, $this->userId);
    }

    public function test_an_entry_fills_the_tank_and_records_its_cost(): void
    {
        $tank = FuelTank::factory()->create();

        $movement = $this->stock->registerEntry($tank->id, '1000', '3.8', 'Distribuidora del Sur', 'F-001234', $this->userId);

        $this->assertSame(FuelMovementType::Entry, $movement->type);
        $this->assertSame('1000.000', $movement->quantity);
        $this->assertSame('3.8000', $movement->unit_cost);
        $this->assertSame('3800.0000', $movement->total);
        $this->assertSame('1000.000', $movement->stock_after);
        $this->assertSame('3.8000', $movement->average_cost_after);
        $this->assertSame('Distribuidora del Sur', $movement->supplier);
        $this->assertSame('F-001234', $movement->invoice_number);
        $this->assertSame($this->userId, $movement->created_by);

        $tank->refresh();
        $this->assertSame('1000.000', $tank->stock);
        $this->assertSame('3.8000', $tank->average_cost);
    }

    public function test_entries_recalculate_the_weighted_average_cost(): void
    {
        $tank = FuelTank::factory()->create();

        $this->entry($tank, '1000', '3.8');
        $second = $this->entry($tank, '500', '4.1');

        $this->assertSame('2050.0000', $second->total);
        $this->assertSame('3.9000', $second->average_cost_after);
        $tank->refresh();
        $this->assertSame('1500.000', $tank->stock);
        $this->assertSame('3.9000', $tank->average_cost);
    }

    public function test_quantities_keep_3_decimals_and_money_4(): void
    {
        $tank = FuelTank::factory()->create();

        $movement = $this->entry($tank, '12.345', '3.9876');

        // 12.345 × 3.9876 = 49.226922
        $this->assertSame('49.2269', $movement->total);
        $this->assertSame('12.345', $tank->fresh()->stock);
        $this->assertSame('3.9876', $tank->fresh()->average_cost);
    }

    public function test_the_average_rounds_to_4_decimals_half_up(): void
    {
        $tank = FuelTank::factory()->create();

        $this->entry($tank, '100', '3');
        $this->entry($tank, '200', '4');

        // (300 + 800) / 300 = 3.6666…
        $this->assertSame('3.6667', $tank->fresh()->average_cost);
    }

    public function test_an_entry_can_fill_the_tank_to_its_capacity_but_not_beyond(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '2000.000']);
        $this->entry($tank, '1500', '3.8');

        try {
            $this->entry($tank, '500.001', '4');
            $this->fail('Se esperaba que la entrada no cupiera.');
        } catch (TankOverCapacityException $e) {
            $this->assertSame('No caben 500.001 galones en el tanque «'.$tank->name.'»: tiene 1500 de 2000 y le caben 500.', $e->getMessage());
            $this->assertSame('gallons', $e->details()[0]['field']);
        }

        $this->assertSame('1500.000', $tank->fresh()->stock);
        $this->assertSame('3.8000', $tank->fresh()->average_cost);
        $this->assertSame(1, $tank->movements()->count());

        $this->entry($tank, '500', '4');
        $this->assertSame('2000.000', $tank->fresh()->stock);
    }

    public function test_an_inactive_tank_takes_no_movements(): void
    {
        $tank = FuelTank::factory()->inactive()->create();

        try {
            $this->entry($tank, '10', '4');
            $this->fail('Se esperaba que el tanque desactivado rechazara la entrada.');
        } catch (FuelTankInactiveException) {
        }

        $this->expectException(FuelTankInactiveException::class);
        $this->stock->adjust($tank->id, '5', 'Medición', $this->userId);
    }

    public function test_an_unknown_tank_is_reported(): void
    {
        $this->expectException(FuelTankNotFoundException::class);
        $this->stock->registerEntry(999999, '10', '4', null, null, $this->userId);
    }

    public function test_an_adjustment_records_the_difference_at_the_average_cost(): void
    {
        $tank = FuelTank::factory()->create();
        $this->entry($tank, '1000', '3.8');
        $this->entry($tank, '500', '4.1');

        $movement = $this->stock->adjust($tank->id, '1480.25', 'Medición con varilla', $this->userId);

        $this->assertSame(FuelMovementType::Adjustment, $movement->type);
        $this->assertSame('-19.750', $movement->quantity);
        $this->assertSame('3.9000', $movement->unit_cost);
        // 19.75 × 3.90 = 77.025
        $this->assertSame('-77.0250', $movement->total);
        $this->assertSame('1480.250', $movement->stock_after);
        $this->assertSame('3.9000', $movement->average_cost_after);
        $this->assertSame('Medición con varilla', $movement->reason);
        $this->assertSame('1480.250', $tank->fresh()->stock);
        $this->assertSame('3.9000', $tank->fresh()->average_cost);
    }

    public function test_a_measurement_equal_to_the_stock_records_nothing(): void
    {
        $tank = FuelTank::factory()->create();
        $this->entry($tank, '100', '4');

        $this->assertNull($this->stock->adjust($tank->id, '100.000', 'Medición', $this->userId));
        $this->assertSame(1, $tank->movements()->count());
    }

    public function test_a_measurement_above_the_capacity_is_rejected(): void
    {
        $tank = FuelTank::factory()->create(['capacity' => '2000.000']);

        try {
            $this->stock->adjust($tank->id, '2000.001', 'Medición', $this->userId);
            $this->fail('Se esperaba que la medición pasara la capacidad.');
        } catch (TankOverCapacityException $e) {
            $this->assertSame('measured_stock', $e->details()[0]['field']);
        }

        $this->assertSame(0, $tank->movements()->count());
    }

    public function test_a_measurement_can_empty_the_tank_and_the_average_is_kept(): void
    {
        $tank = FuelTank::factory()->create();
        $this->entry($tank, '100', '4');

        $this->stock->adjust($tank->id, '0', 'Tanque vacío', $this->userId);

        $this->assertSame('0.000', $tank->fresh()->stock);
        $this->assertSame('4.0000', $tank->fresh()->average_cost);

        // La siguiente entrada parte de cero: toma su propio costo.
        $this->entry($tank, '50', '4.5');
        $this->assertSame('4.5000', $tank->fresh()->average_cost);
    }

    public function test_the_stored_stock_always_equals_the_sum_of_the_movements(): void
    {
        $tank = FuelTank::factory()->create();

        $this->entry($tank, '812.457', '3.8123');
        $this->stock->adjust($tank->id, '800.001', 'Medición', $this->userId);
        $this->entry($tank, '333.333', '4.0001');
        $this->stock->adjust($tank->id, '1140.5', 'Medición', $this->userId);
        $this->entry($tank, '0.001', '9999.9999');

        $running = '0';
        foreach ($tank->movements()->orderBy('id')->get() as $movement) {
            $running = bcadd($running, $movement->quantity, 3);
            $this->assertSame($running, $movement->stock_after, "Movimiento {$movement->id}");
        }

        $tank->refresh();
        $this->assertSame('1140.501', $tank->stock);
        $this->assertSame($running, $tank->stock);
        $this->assertSame($tank->movements()->latest('id')->first()->average_cost_after, $tank->average_cost);
    }

    public function test_a_movement_cannot_be_edited_or_deleted(): void
    {
        $tank = FuelTank::factory()->create();
        $movement = $this->entry($tank, '10', '4');

        try {
            $movement->update(['reason' => 'otro']);
            $this->fail('Se esperaba que el movimiento no se pudiera editar.');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $movement->delete();
    }
}
