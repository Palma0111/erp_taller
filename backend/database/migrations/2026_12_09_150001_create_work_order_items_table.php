<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Líneas de una OT: mano de obra o repuestos. El subtotal y el total se
 * calculan; DECIMAL evita los errores de redondeo de los flotantes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')
                ->index()
                ->constrained('work_orders')
                ->cascadeOnDelete();
            // Valores definidos por App\Modules\WorkOrders\Enums\WorkOrderItemType.
            $table->string('type', 10);
            $table->string('description', 255);
            $table->decimal('quantity', 10, 2);
            $table->decimal('unit_price', 12, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_items');
    }
};
