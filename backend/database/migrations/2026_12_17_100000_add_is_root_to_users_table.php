<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuenta root. Vale 1 en ella y null en las demás: como UNIQUE admite muchos
 * null pero un solo 1, la base garantiza que haya una sola.
 *
 * Reemplaza al rol «it», que no llegó a publicarse: quien lo tenga queda como
 * administrador. Eso no se deshace al revertir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_root')->nullable()->unique()->after('is_active');
        });

        DB::table('users')->where('role', 'it')->update(['role' => 'admin']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['is_root']);
            $table->dropColumn('is_root');
        });
    }
};
