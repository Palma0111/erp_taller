<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de trabajo (OT). No hay columna de folio: OT-000123 se arma con el
 * id. No hay total: se calcula con las líneas. Las OT nunca se borran, se
 * cancelan; por eso vehículo, cliente y usuario quedan protegidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            // Sin índice propio: lo cubre (vehicle_id, status), que también sirve al
            // historial del vehículo y a la regla de una sola OT abierta.
            $table->foreignId('vehicle_id')
                ->constrained('vehicles')
                ->restrictOnDelete();
            // El cliente al momento de la orden, aunque el vehículo cambie de dueño.
            $table->foreignId('client_id')
                ->index()
                ->constrained('clients')
                ->restrictOnDelete();
            $table->foreignId('created_by')
                ->index()
                ->constrained('users')
                ->restrictOnDelete();
            // Valores definidos por App\Modules\WorkOrders\Enums\WorkOrderStatus.
            $table->string('status', 20)->index();
            $table->unsignedInteger('mileage_in');
            $table->text('reported_issue');
            $table->text('diagnosis')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('promised_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_orders');
    }
};
