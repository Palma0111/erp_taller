<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de repuestos. La existencia (stock) se guarda para consultarla sin
 * sumar el historial, pero solo cambia junto con un movimiento de
 * stock_movements. Un producto con movimientos no se borra: se desactiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            // Sin espacios a los lados y en mayúsculas; lo normaliza el modelo.
            $table->string('code', 30)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('unit', 20);
            // Costo de la última entrada y precio de venta por unidad.
            $table->decimal('cost', 12, 2)->default(0);
            $table->decimal('price', 12, 2);
            // Misma escala que la cantidad de una línea de orden.
            $table->decimal('min_stock', 10, 2)->default(0);
            $table->decimal('stock', 10, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
