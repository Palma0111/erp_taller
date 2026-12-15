<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Fuel\Exceptions\InsufficientFuelException;
use App\Modules\Fuel\Models\Driver;
use App\Modules\Fuel\Models\FleetVehicle;
use App\Modules\Fuel\Models\FuelDispatch;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelDispatchService;
use App\Modules\Fuel\Services\FuelStockService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dos despachos simultáneos del mismo tanque no pueden partir de la misma
 * existencia: el segundo espera al primero y nunca deja el tanque en negativo.
 *
 * Usa una segunda conexión a la base, que solo ve datos confirmados. Por eso
 * no usa RefreshDatabase: confirma los datos y vacía las tablas al terminar.
 */
class FuelDispatchConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** Código de MySQL/MariaDB: se agotó la espera de un bloqueo. */
    private const LOCK_WAIT_TIMEOUT = 1205;

    private const SECOND_CONNECTION = 'fuel_dispatch_concurrency_test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.'.self::SECOND_CONNECTION => config('database.connections.'.config('database.default'))]);
    }

    protected function tearDown(): void
    {
        DB::purge(self::SECOND_CONNECTION);
        DB::statement('SET SESSION innodb_lock_wait_timeout = DEFAULT');
        // Lo confirmado no lo revierte nadie: se vacía para el resto de la suite.
        $this->truncateDatabaseTables();

        parent::tearDown();
    }

    public function test_a_dispatch_waits_for_another_and_never_leaves_the_tank_negative(): void
    {
        $userId = User::factory()->create()->id;
        $tank = FuelTank::factory()->create();
        $this->app->make(FuelStockService::class)->registerEntry($tank->id, '20', '4', null, null, $userId);
        $vehicle = FleetVehicle::factory()->create(['odometer' => 1000]);
        $driver = Driver::factory()->create();
        $dispatches = $this->app->make(FuelDispatchService::class);
        $data = [
            'fuel_tank_id' => $tank->id,
            'fleet_vehicle_id' => $vehicle->id,
            'driver_id' => $driver->id,
            'gallons' => '15',
            'odometer' => 1200,
        ];

        // Otro despacho bloquea el tanque: ya leyó los 20 galones.
        $other = DB::connection(self::SECOND_CONNECTION);
        $other->beginTransaction();
        $this->assertSame('20.000', $other->table('fuel_tanks')->where('id', $tank->id)->lockForUpdate()->value('stock'));

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $dispatches->dispatch($data, $userId);
            $this->fail('Se esperaba que el despacho esperara el bloqueo del tanque.');
        } catch (QueryException $e) {
            $this->assertSame(self::LOCK_WAIT_TIMEOUT, $e->errorInfo[1]);
        }

        // El otro saca 15 galones y termina.
        $other->table('fuel_tanks')->where('id', $tank->id)->update(['stock' => '5.000']);
        $other->commit();

        // Liberado el bloqueo, este ve los 5 que quedan: sus 15 ya no alcanzan.
        try {
            $dispatches->dispatch($data, $userId);
            $this->fail('Se esperaba que no alcanzara el combustible.');
        } catch (InsufficientFuelException $e) {
            $this->assertSame('5.000', $e->available);
        }

        $this->assertSame('5.000', $tank->fresh()->stock);
        $this->assertSame(0, FuelDispatch::query()->count());

        $dispatches->dispatch([...$data, 'gallons' => '5'], $userId);
        $this->assertSame('0.000', $tank->fresh()->stock);
    }
}
