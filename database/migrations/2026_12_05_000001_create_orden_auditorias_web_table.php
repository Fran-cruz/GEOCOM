<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orden_auditorias_web', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('orden_id');
            $table->string('numero_orden', 50)->nullable();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('usuario_nombre');
            $table->json('cambios');
            $table->json('datos_nuevos');
            $table->timestamps();

            $table->index(['orden_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orden_auditorias_web');
    }
};
