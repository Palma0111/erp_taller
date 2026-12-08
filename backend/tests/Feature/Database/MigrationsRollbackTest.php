<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Comprueba que los métodos down de clients y vehicles funcionan y que el
 * esquema se puede volver a crear. No usa RefreshDatabase porque los cambios
 * de esquema no se pueden revertir con una transacción; al terminar deja la
 * base migrada para el resto de la suite.
 */
class MigrationsRollbackTest extends TestCase
{
    private const MIGRATIONS = [
        'database/migrations/2026_12_08_150000_create_clients_table.php',
        'database/migrations/2026_12_08_150001_create_vehicles_table.php',
    ];

    public function test_clients_and_vehicles_migrations_can_be_rolled_back_and_reapplied(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('clients'));
        $this->assertTrue(Schema::hasTable('vehicles'));

        $this->artisan('migrate:rollback', ['--path' => self::MIGRATIONS])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('vehicles'));
        $this->assertFalse(Schema::hasTable('clients'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertTrue(Schema::hasTable('clients'));
        $this->assertTrue(Schema::hasTable('vehicles'));
    }
}
