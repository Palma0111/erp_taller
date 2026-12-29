<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El taller solo atiende la flota de la empresa: las órdenes pasan a apuntar
 * al vehículo de la flota y al conductor que lo traía al abrirla, y se quitan
 * los clientes y los vehículos del taller.
 *
 * Las órdenes existentes apuntan a vehículos del taller, y el inventario
 * guarda sus salidas, así que no se pueden mover ni borrar sin descuadrar las
 * existencias. Si ya hay órdenes, la migración se detiene: hay que empezar de
 * cero con migrate:fresh.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('work_orders')->exists()) {
            throw new RuntimeException(
                'Hay órdenes de trabajo sobre vehículos del taller. Esta migración no las mueve: '
                .'ejecuta `php artisan migrate:fresh` (borra todos los datos) y después `php artisan db:seed`.',
            );
        }

        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropForeign(['vehicle_id']);
            $table->dropForeign(['client_id']);
            $table->dropIndex(['vehicle_id', 'status']);
            $table->dropIndex(['client_id']);
            $table->dropColumn(['vehicle_id', 'client_id']);
        });

        Schema::table('work_orders', function (Blueprint $table) {
            // Sin índice propio: lo cubre (fleet_vehicle_id, status), que también
            // sirve al historial del vehículo y a la regla de una sola OT abierta.
            $table->foreignId('fleet_vehicle_id')
                ->after('id')
                ->constrained('fleet_vehicles')
                ->restrictOnDelete();
            // El conductor que traía el vehículo al abrirla, aunque después la
            // API le asigne otro. Vacío si el vehículo no tenía conductor.
            $table->foreignId('driver_id')
                ->nullable()
                ->after('fleet_vehicle_id')
                ->index()
                ->constrained('drivers')
                ->restrictOnDelete();

            $table->index(['fleet_vehicle_id', 'status']);
        });

        Schema::table('fleet_vehicles', function (Blueprint $table) {
            $table->dropForeign(['vehicle_id']);
            $table->dropColumn('vehicle_id');
        });

        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('clients');
    }

    public function down(): void
    {
        if (DB::table('work_orders')->exists()) {
            throw new RuntimeException('Hay órdenes sobre la flota; ejecuta `php artisan migrate:fresh` para volver atrás.');
        }

        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('phone', 20);
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->index()->constrained('clients')->restrictOnDelete();
            $table->string('plate', 15)->unique();
            $table->string('brand', 50);
            $table->string('model', 50);
            $table->string('color', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('mileage');
            $table->char('vin', 17)->nullable()->unique();
            $table->timestamps();
        });

        Schema::table('fleet_vehicles', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->nullable()->index()->constrained('vehicles')->nullOnDelete();
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropForeign(['fleet_vehicle_id']);
            $table->dropForeign(['driver_id']);
            $table->dropIndex(['fleet_vehicle_id', 'status']);
            $table->dropIndex(['driver_id']);
            $table->dropColumn(['fleet_vehicle_id', 'driver_id']);
        });

        Schema::table('work_orders', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->after('id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('client_id')->after('vehicle_id')->index()->constrained('clients')->restrictOnDelete();
            $table->index(['vehicle_id', 'status']);
        });
    }
};
