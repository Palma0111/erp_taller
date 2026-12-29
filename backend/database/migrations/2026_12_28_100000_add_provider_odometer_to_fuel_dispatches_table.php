<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El kilometraje que tenía el vehículo según el proveedor al despachar. Con él
 * se revisa el primer despacho, que no tiene otro anterior. Los despachos ya
 * guardados quedan en null: ese dato no se conservó.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fuel_dispatches', function (Blueprint $table) {
            $table->unsignedInteger('provider_odometer')->nullable()->after('odometer');
        });
    }

    public function down(): void
    {
        Schema::table('fuel_dispatches', function (Blueprint $table) {
            $table->dropColumn('provider_odometer');
        });
    }
};
