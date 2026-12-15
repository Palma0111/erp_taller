<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de las sincronizaciones de la flota: cuándo corrió cada una, cómo
 * terminó, cuántos registros cambió y cuáles omitió.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_sync_runs', function (Blueprint $table) {
            $table->id();
            // command (tarea programada o terminal) o manual (botón en la interfaz).
            $table->string('trigger', 10);
            // Quién la pidió desde la interfaz; null si fue la tarea programada.
            $table->foreignId('triggered_by')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            // running, succeeded o failed.
            $table->string('status', 10)->index();
            $table->timestamp('started_at')->index();
            $table->timestamp('finished_at')->nullable();
            // Por vehículos y conductores: created, updated, reactivated, deactivated, skipped.
            $table->json('summary')->nullable();
            // Registros omitidos: tipo, external_id y sus problemas.
            $table->json('skipped')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_sync_runs');
    }
};
