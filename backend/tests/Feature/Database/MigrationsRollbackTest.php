<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Comprueba que los métodos down de clients, vehicles, las órdenes de trabajo
 * y el inventario funcionan y que el esquema se puede volver a crear. Cada
 * tabla se revierte junto con las que la referencian: las órdenes apuntan a
 * vehicles, los movimientos de inventario a las órdenes, la flota del
 * combustible a vehicles y los despachos a la flota. No usa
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
        'database/migrations/2026_12_10_160000_create_products_table.php',
        'database/migrations/2026_12_10_160001_create_stock_movements_table.php',
        'database/migrations/2026_12_10_160002_add_product_id_to_work_order_items_table.php',
        'database/migrations/2026_12_15_150001_create_fleet_vehicles_table.php',
        'database/migrations/2026_12_15_170000_create_fuel_dispatches_table.php',
        'database/migrations/2026_12_15_170001_add_fuel_dispatch_id_to_fuel_movements_table.php',
    ];

    private const TABLES = ['clients', 'vehicles', 'work_orders', 'work_order_items', 'products', 'stock_movements', 'fleet_vehicles', 'fuel_dispatches'];

    public function test_clients_and_vehicles_migrations_can_be_rolled_back_and_reapplied(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->assertTablesExist(true);

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $this->assertTablesExist(false);

        $this->artisan('migrate')->assertSuccessful();
        $this->assertTablesExist(true);
        $this->assertTrue(Schema::hasColumn('work_orders', 'started_at'));
        $this->assertTrue(Schema::hasColumn('work_order_items', 'product_id'));
        $this->assertTrue(Schema::hasColumn('fuel_movements', 'fuel_dispatch_id'));
    }

    private function assertTablesExist(bool $expected): void
    {
        foreach (self::TABLES as $table) {
            $this->assertSame($expected, Schema::hasTable($table), "Tabla {$table}");
        }
    }
}
