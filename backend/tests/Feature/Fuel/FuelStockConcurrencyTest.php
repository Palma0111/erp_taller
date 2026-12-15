<?php

namespace Tests\Feature\Fuel;

use App\Models\User;
use App\Modules\Fuel\Models\FuelTank;
use App\Modules\Fuel\Services\FuelStockService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Dos entradas simultáneas al mismo tanque no pueden partir de la misma
 * existencia: la segunda espera a que la primera termine, y no se pierden
 * galones.
 *
 * Usa una segunda conexión a la base, que solo ve datos confirmados. Por eso
 * no usa RefreshDatabase (todo quedaría dentro de una transacción sin
 * confirmar): confirma los datos y vacía las tablas antes y después.
 */
class FuelStockConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /** Código de MySQL/MariaDB: se agotó la espera de un bloqueo. */
    private const LOCK_WAIT_TIMEOUT = 1205;

    private const SECOND_CONNECTION = 'fuel_concurrency_test';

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

    public function test_an_entry_waits_while_another_transaction_holds_the_tank(): void
    {
        $userId = User::factory()->create()->id;
        $tank = FuelTank::factory()->create(['capacity' => '2000.000']);
        $stock = $this->app->make(FuelStockService::class);
        $stock->registerEntry($tank->id, '1000', '3.8', null, null, $userId);

        // Otra entrada bloquea el tanque y todavía no termina: ya leyó 1000 galones.
        $other = DB::connection(self::SECOND_CONNECTION);
        $other->beginTransaction();
        $seen = $other->table('fuel_tanks')->where('id', $tank->id)->lockForUpdate()->value('stock');
        $this->assertSame('1000.000', $seen);

        // Esta espera como mucho 1 segundo en lugar de los 50 por defecto.
        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            $stock->registerEntry($tank->id, '600', '4', null, null, $userId);
            $this->fail('Se esperaba que la entrada esperara el bloqueo del tanque.');
        } catch (QueryException $e) {
            $this->assertSame(self::LOCK_WAIT_TIMEOUT, $e->errorInfo[1]);
        }

        // La otra termina su entrada de 300 galones.
        $other->table('fuel_tanks')->where('id', $tank->id)->update(['stock' => '1300.000']);
        $other->table('fuel_movements')->insert([
            'fuel_tank_id' => $tank->id,
            'type' => 'entry',
            'quantity' => '300.000',
            'unit_cost' => '3.8000',
            'total' => '1140.0000',
            'stock_after' => '1300.000',
            'average_cost_after' => '3.8000',
            'created_by' => $userId,
            'created_at' => now(),
        ]);
        $other->commit();

        // Liberado el bloqueo, esta parte de los 1300 que dejó la otra: la de
        // 600 sí cabe (1900) y no se pierde ningún galón.
        $stock->registerEntry($tank->id, '600', '4', null, null, $userId);

        $tank->refresh();
        $this->assertSame('1900.000', $tank->stock);
        $this->assertSame('1900.000', bcadd((string) $tank->movements()->sum('quantity'), '0', 3));
        $this->assertSame(3, $tank->movements()->count());
    }
}
