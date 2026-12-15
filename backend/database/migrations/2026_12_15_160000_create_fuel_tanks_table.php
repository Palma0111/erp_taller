<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanques propios de la empresa. Los galones llevan 3 decimales y el costo por
 * galón 4. La existencia y el costo promedio solo los cambia FuelStockService,
 * junto con su movimiento en fuel_movements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_tanks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            // Valores definidos por App\Modules\Fuel\Enums\FuelType.
            $table->string('fuel_type', 10)->index();
            $table->decimal('capacity', 12, 3);
            $table->decimal('min_stock', 12, 3)->default(0);
            $table->decimal('stock', 12, 3)->default(0);
            // Costo promedio ponderado por galón de lo que hay en el tanque.
            $table->decimal('average_cost', 12, 4)->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_tanks');
    }
};
