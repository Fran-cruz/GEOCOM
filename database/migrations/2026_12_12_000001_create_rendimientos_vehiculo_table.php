<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Historial de lecturas del odómetro por vehículo. De aquí sale el rendimiento vigente
// (vehiculos.rendimiento_km_litro), que es el campo que siguen leyendo estimador y reportes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rendimientos_vehiculo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehiculo_id')->constrained('vehiculos')->cascadeOnDelete();
            // Las filas iniciales (base de la cadena) no tienen línea de orden
            $table->foreignId('detalle_orden_id')->nullable()->unique()
                ->constrained('detalle_ordenes')->nullOnDelete();
            $table->unsignedInteger('kilometraje')->nullable();     // lectura del odómetro (km)
            $table->unsignedInteger('km_recorridos')->nullable();   // diferencia con la lectura anterior
            $table->decimal('litros_base', 10, 2)->nullable();      // litros de la carga anterior
            $table->decimal('rendimiento_km_litro', 5, 2)->nullable();
            $table->enum('origen', ['inicial', 'calculado', 'corregido']);
            $table->boolean('valido')->default(true);               // si cuenta para el promedio
            $table->timestamp('fecha_lectura')->useCurrent();
            $table->foreignId('corregido_por')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nota', 500)->nullable();
            $table->timestamps();

            $table->index(['vehiculo_id', 'fecha_lectura']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rendimientos_vehiculo');
    }
};
