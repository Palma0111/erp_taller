<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')
                ->index()
                ->constrained('clients')
                ->restrictOnDelete();
            // La placa se guarda normalizada: mayúsculas, sin espacios ni guiones.
            $table->string('plate', 15)->unique();
            $table->string('brand', 50);
            $table->string('model', 50);
            $table->string('color', 30);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('mileage');
            // Opcional; UNIQUE admite varios NULL, así que los vehículos sin VIN no chocan.
            $table->char('vin', 17)->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
