<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Comprueba que los métodos down de clients, vehicles y las órdenes de trabajo
 * funcionan y que el esquema se puede volver a crear. Las órdenes apuntan a
 * vehicles, así que se revierten junto con ellas, primero. No usa
 * RefreshDatabase porque los cambios de esquema no se pueden revertir con una
 * transacción; al terminar deja la base migrada para el resto de la suite.
 */
class MigrationsRollbackTest extends TestCase
{
    private const MIGRATIONS = [
        'database/migrations/2026_12_08_150000_create_clients_table.php',
        'database/migrations/2026_12_08_150001_create_vehicles_table.php',
        'database/migrations/2026_12_09_150000_create_work_orders_table.php',
        'database/migrations/2026_12_09_150001_create_work_order_items_table.php',
        'database/migrations/2026_12_10_150000_add_started_at_to_work_orders_table.php',
    ];

    private const TABLES = ['clients', 'vehicles', 'work_orders', 'work_order_items'];

    public function test_clients_and_vehicles_migrations_can_be_rolled_back_and_reapplied(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->assertTablesExist(true);

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $this->assertTablesExist(false);

        $this->artisan('migrate')->assertSuccessful();
        $this->assertTablesExist(true);
        $this->assertTrue(Schema::hasColumn('work_orders', 'started_at'));
    }

    private function assertTablesExist(bool $expected): void
    {
        foreach (self::TABLES as $table) {
            $this->assertSame($expected, Schema::hasTable($table), "Tabla {$table}");
        }
    }
}
