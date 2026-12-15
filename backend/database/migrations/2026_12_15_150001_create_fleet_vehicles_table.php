<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copia interna de los vehículos de la flota que manda el proveedor, más los
 * datos propios del ERP que el proveedor no trae. La sincronización escribe
 * los datos del proveedor y nunca toca los propios; un vehículo no se borra,
 * se desactiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_vehicles', function (Blueprint $table) {
            $table->id();
            // Identificador en el proveedor: la llave de la sincronización.
            $table->string('external_id', 64)->unique();

            // --- Datos del proveedor (solo lectura en el ERP) -----------------
            // Normalizada como en vehicles. No es única: es dato del proveedor.
            $table->string('plate', 15)->index();
            $table->string('brand', 50)->nullable();
            $table->string('model', 50)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            // Valores definidos por App\Modules\Fuel\Enums\FuelType.
            $table->string('fuel_type', 10);
            // Galones con 3 decimales.
            $table->decimal('provider_tank_capacity', 10, 3)->nullable();
            $table->unsignedInteger('odometer')->nullable();
            // Como lo manda el proveedor; driver_id es el conductor ya resuelto.
            $table->string('driver_external_id', 64)->nullable();
            $table->foreignId('driver_id')
                ->nullable()
                ->index()
                ->constrained('drivers')
                ->nullOnDelete();

            // --- Datos propios del ERP ----------------------------------------
            // Se usa si el proveedor no trae la capacidad del tanque.
            $table->decimal('local_tank_capacity', 10, 3)->nullable();
            // Rendimiento esperado, en km por galón.
            $table->decimal('expected_km_per_gallon', 8, 2)->nullable();

            // Expediente del taller con la misma placa, si existe.
            $table->foreignId('vehicle_id')
                ->nullable()
                ->index()
                ->constrained('vehicles')
                ->nullOnDelete();

            // Huella de los datos del proveedor; si no cambia, no se escribe nada.
            $table->char('content_hash', 64);
            // Última vez que la sincronización escribió sus datos.
            $table->timestamp('synced_at');
            // Falso si el proveedor lo manda inactivo o si dejó de mandarlo.
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_vehicles');
    }
};
