<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migración del rol deja a los usuarios que ya existían como
 * administradores activos, y se puede revertir (Issue #52). No usa
 * RefreshDatabase porque los cambios de esquema no se revierten con una
 * transacción; al terminar deja la base migrada y vacía.
 */
class UsersRoleMigrationTest extends TestCase
{
    private const MIGRATION = 'database/migrations/2026_12_10_170000_add_role_and_is_active_to_users_table.php';

    public function test_existing_users_become_active_administrators(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->artisan('migrate:rollback', ['--path' => [self::MIGRATION]])->assertSuccessful();
        $this->assertFalse(Schema::hasColumn('users', 'role'));
        $this->assertFalse(Schema::hasColumn('users', 'is_active'));

        foreach (['ana@taller.test', 'luis@taller.test'] as $email) {
            DB::table('users')->insert([
                'name' => 'Usuario previo',
                'email' => $email,
                'password' => 'sin-uso',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame(
            [['admin', 1], ['admin', 1]],
            DB::table('users')->orderBy('id')->get(['role', 'is_active'])
                ->map(fn (object $row): array => [$row->role, (int) $row->is_active])->all(),
        );

        $this->artisan('migrate:fresh')->assertSuccessful();
    }

    public function test_role_is_required_once_migrated(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();

        $column = collect(Schema::getColumns('users'))->firstWhere('name', 'role');

        $this->assertFalse($column['nullable']);
        $this->assertNull($column['default']);
    }
}
