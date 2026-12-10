<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rol y estado de cada usuario.
 *
 * El rol no tiene valor por defecto: se agrega vacío, los usuarios que ya
 * existen quedan como administradores (antes podían hacer todo) y luego se
 * vuelve obligatorio. Así, ningún usuario nuevo recibe un rol sin elegirlo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->nullable()->after('email');
            $table->boolean('is_active')->default(true)->after('role');
        });

        DB::table('users')->whereNull('role')->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 30)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active']);
        });
    }
};
