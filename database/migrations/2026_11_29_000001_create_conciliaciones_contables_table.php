<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conciliaciones_contables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('detalle_orden_id')->unique()->constrained('detalle_ordenes')->cascadeOnDelete();
            $table->decimal('monto_real', 10, 2)->nullable();
            $table->text('motivo_diferencia')->nullable();
            $table->enum('estado', ['pendiente', 'cerrada'])->default('pendiente');
            $table->foreignId('registrado_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('cerrado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('cerrada_en')->nullable();
            $table->foreignId('reabierto_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('motivo_reapertura')->nullable();
            $table->timestamp('reabierta_en')->nullable();
            $table->timestamps();

            $table->index(['estado', 'cerrada_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conciliaciones_contables');
    }
};
