<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Despachos de combustible de un tanque a un vehículo de la flota. No se
 * borran ni se editan: un error se corrige anulando el despacho, que devuelve
 * los galones al tanque. Los galones llevan 3 decimales y el dinero 4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fuel_tank_id')->index()->constrained('fuel_tanks')->restrictOnDelete();
            $table->foreignId('fleet_vehicle_id')->constrained('fleet_vehicles')->restrictOnDelete();
            $table->foreignId('driver_id')->index()->constrained('drivers')->restrictOnDelete();
            $table->decimal('gallons', 12, 3);
            $table->unsignedInteger('odometer');
            // Km desde el despacho anterior del vehículo y el rendimiento que da;
            // vacíos en el primer despacho.
            $table->unsignedInteger('distance')->nullable();
            $table->decimal('km_per_gallon', 14, 2)->nullable();
            // Lecturas del medidor de la bomba, opcionales.
            $table->decimal('meter_start', 12, 3)->nullable();
            $table->decimal('meter_end', 12, 3)->nullable();
            // Costo promedio del tanque al despachar y total = galones × costo.
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('total', 14, 4);
            // Valores definidos por App\Modules\Fuel\Enums\FuelDispatchSource.
            $table->string('source', 10)->default('manual');
            // Identificador del despacho en la bomba, para no registrarlo dos veces.
            $table->string('external_ref', 64)->nullable()->unique();
            $table->foreignId('dispatched_by')->index()->constrained('users')->restrictOnDelete();
            $table->timestamp('dispatched_at')->index();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            // El último despacho de un vehículo: kilometraje y rendimiento.
            $table->index(['fleet_vehicle_id', 'voided_at', 'dispatched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_dispatches');
    }
};
