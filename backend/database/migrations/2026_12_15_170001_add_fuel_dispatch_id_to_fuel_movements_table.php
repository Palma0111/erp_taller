<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El despacho de un movimiento `dispatch` o `void`. Las entradas y los
 * ajustes no lo llevan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fuel_movements', function (Blueprint $table) {
            $table->foreignId('fuel_dispatch_id')
                ->nullable()
                ->after('fuel_tank_id')
                ->index()
                ->constrained('fuel_dispatches')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fuel_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fuel_dispatch_id');
        });
    }
};
