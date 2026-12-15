<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Copia interna de los conductores que manda el proveedor de la flota. La
 * llena la sincronización; un conductor no se borra, se desactiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->id();
            // Identificador en el proveedor: la llave de la sincronización.
            $table->string('external_id', 64)->unique();
            $table->string('name', 150);
            $table->string('license_number', 50)->nullable();
            // Huella de los datos del proveedor; si no cambia, no se escribe nada.
            $table->char('content_hash', 64);
            // Última vez que la sincronización escribió sus datos.
            $table->timestamp('synced_at');
            // Falso si el proveedor lo manda inactivo o si dejó de mandarlo.
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drivers');
    }
};
