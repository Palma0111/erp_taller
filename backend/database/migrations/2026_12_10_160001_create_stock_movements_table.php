<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de existencias. Cada movimiento suma o resta (quantity con signo)
 * y guarda la existencia que dejó. No se edita ni se borra: un error se
 * corrige con otro movimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            // El índice también ordena el historial de un producto por id.
            $table->foreignId('product_id')
                ->index()
                ->constrained('products')
                ->restrictOnDelete();
            // Valores definidos por App\Modules\Inventory\Enums\StockMovementType.
            $table->string('type', 20);
            $table->decimal('quantity', 10, 2);
            $table->decimal('stock_after', 10, 2);
            // Solo en entradas.
            $table->decimal('unit_cost', 12, 2)->nullable();
            // La orden se guarda aparte de la línea: las líneas se borran al
            // quitarlas, y el historial debe seguir diciendo a qué orden fue la pieza.
            $table->foreignId('work_order_id')
                ->nullable()
                ->index()
                ->constrained('work_orders')
                ->restrictOnDelete();
            $table->foreignId('work_order_item_id')
                ->nullable()
                ->index()
                ->constrained('work_order_items')
                ->nullOnDelete();
            $table->foreignId('created_by')
                ->index()
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('reason', 255)->nullable();
            // Sin updated_at: un movimiento no cambia.
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
