<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Comprueba que los métodos down funcionan y que el esquema se puede volver a
 * crear. Primero revierte la migración que pasa las órdenes a la flota y
 * quita clientes y vehículos del taller; después, las de clients, vehicles,
 * las órdenes y el inventario, cada tabla junto con las que la referencian.
 * No usa RefreshDatabase porque los cambios de esquema no se pueden revertir
 * con una transacción; al terminar deja la base migrada para el resto de la
 * suite.
 */
class MigrationsRollbackTest extends TestCase
{
    private const FLEET_MIGRATION = 'database/migrations/2026_12_18_100000_work_orders_on_fleet_vehicles.php';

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
        'database/migrations/2026_12_28_100000_add_provider_odometer_to_fuel_dispatches_table.php',
    ];

    private const TABLES = ['work_orders', 'work_order_items', 'products', 'stock_movements', 'fleet_vehicles', 'fuel_dispatches'];

    public function test_migrations_can_be_rolled_back_and_reapplied(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->assertFleetSchema();

        $this->artisan('migrate:rollback', ['--path' => [self::FLEET_MIGRATION]])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('clients'));
        $this->assertTrue(Schema::hasTable('vehicles'));
        $this->assertTrue(Schema::hasColumns('work_orders', ['vehicle_id', 'client_id']));
        $this->assertFalse(Schema::hasColumn('work_orders', 'fleet_vehicle_id'));
        $this->assertTrue(Schema::hasColumn('fleet_vehicles', 'vehicle_id'));

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATIONS])->assertSuccessful();
        foreach ([...self::TABLES, 'clients', 'vehicles'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "Tabla {$table}");
        }

        $this->artisan('migrate')->assertSuccessful();
        $this->assertFleetSchema();
        $this->assertTrue(Schema::hasColumn('work_orders', 'started_at'));
        $this->assertTrue(Schema::hasColumn('work_order_items', 'product_id'));
        $this->assertTrue(Schema::hasColumn('fuel_movements', 'fuel_dispatch_id'));
        $this->assertTrue(Schema::hasColumn('fuel_dispatches', 'provider_odometer'));
    }

    /** Las órdenes apuntan a la flota y ya no hay clientes ni vehículos del taller. */
    private function assertFleetSchema(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabla {$table}");
        }
        $this->assertFalse(Schema::hasTable('clients'));
        $this->assertFalse(Schema::hasTable('vehicles'));
        $this->assertTrue(Schema::hasColumns('work_orders', ['fleet_vehicle_id', 'driver_id']));
        $this->assertFalse(Schema::hasColumn('work_orders', 'vehicle_id'));
        $this->assertFalse(Schema::hasColumn('work_orders', 'client_id'));
        $this->assertFalse(Schema::hasColumn('fleet_vehicles', 'vehicle_id'));
    }
}
