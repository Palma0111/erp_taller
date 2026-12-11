<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Datos del taller: nombre, datos fiscales y contacto. El cobro y la factura
 * los usarán.
 *
 * Es una sola fila, con id 1, y la crea esta migración: la API solo la lee y
 * la actualiza, así que nunca hay dos (WorkshopSettingsRepository la vuelve a
 * crear si faltara). Mientras no tenga nombre comercial, el taller está "sin
 * configurar".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workshop_settings', function (Blueprint $table) {
            $table->id();
            $table->string('trade_name', 150)->nullable();
            $table->string('legal_name', 200)->nullable();
            // Solo dígitos, como los pide Hacienda en los DTE: 14 (NIT) o 9 (DUI).
            $table->string('nit', 14)->nullable();
            // Solo dígitos, incluido el verificador.
            $table->string('nrc', 8)->nullable();
            $table->string('economic_activity', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->foreignId('updated_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();
        });

        DB::table('workshop_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('workshop_settings');
    }
};
