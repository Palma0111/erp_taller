<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración de los datos del taller crea su única fila, vacía, y se puede
 * revertir (Issue #54). No usa RefreshDatabase porque los cambios de esquema
 * no se revierten con una transacción; al terminar deja la base migrada.
 */
class WorkshopSettingsMigrationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_12_10_180000_create_workshop_settings_table.php';

    public function test_creates_the_single_empty_row_and_can_be_rolled_back(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();

        $this->assertSame(1, DB::table('workshop_settings')->count());
        $this->assertNull(DB::table('workshop_settings')->value('trade_name'));

        $this->artisan('migrate:rollback', ['--path' => [self::MIGRATION]])->assertSuccessful();
        $this->assertFalse(Schema::hasTable('workshop_settings'));

        $this->artisan('migrate')->assertSuccessful();
        $this->assertSame(1, DB::table('workshop_settings')->count());
    }

    public function test_the_editor_cannot_be_deleted(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();

        $foreignKey = collect(Schema::getForeignKeys('workshop_settings'))->firstWhere('columns', ['updated_by']);

        $this->assertSame('users', $foreignKey['foreign_table']);
        $this->assertSame('restrict', strtolower((string) $foreignKey['on_delete']));
    }
}
