<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Producto del catálogo de una línea de repuesto. Es opcional: la mano de obra
 * y los repuestos comprados para un vehículo en particular no lo llevan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_order_items', function (Blueprint $table) {
            $table->foreignId('product_id')
                ->nullable()
                ->after('type')
                ->index()
                ->constrained('products')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
        });
    }
};
