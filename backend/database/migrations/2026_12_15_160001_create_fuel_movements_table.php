<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de un tanque. Cada movimiento suma o resta galones (quantity con
 * signo), con su costo por galón y su total, y guarda la existencia y el
 * costo promedio que dejó. No se edita ni se borra: un error se corrige con
 * otro movimiento. El enlace al despacho llega con los despachos (S6-T5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_movements', function (Blueprint $table) {
            $table->id();
            // El índice también ordena el historial de un tanque por id.
            $table->foreignId('fuel_tank_id')
                ->index()
                ->constrained('fuel_tanks')
                ->restrictOnDelete();
            // Valores definidos por App\Modules\Fuel\Enums\FuelMovementType.
            $table->string('type', 20);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_cost', 12, 4);
            $table->decimal('total', 14, 4);
            $table->decimal('stock_after', 12, 3);
            $table->decimal('average_cost_after', 12, 4);
            // Solo en entradas.
            $table->string('supplier', 150)->nullable();
            $table->string('invoice_number', 50)->nullable();
            $table->string('reason', 255)->nullable();
            $table->foreignId('created_by')
                ->index()
                ->constrained('users')
                ->restrictOnDelete();
            // Sin updated_at: un movimiento no cambia.
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_movements');
    }
};
