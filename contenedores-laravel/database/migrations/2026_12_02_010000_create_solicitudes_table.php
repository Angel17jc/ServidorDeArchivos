<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Solicitudes dirigidas al responsable del Nodo L5 (productor del evento SolicitudCreada)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes', function (Blueprint $table) {
            $table->id();
            $table->string('asunto', 120);
            $table->text('detalle')->nullable();
            $table->string('solicitante', 80);
            $table->string('estado', 20)->default('pendiente');
            $table->string('correlation_id', 100)->index();
            $table->timestamps(3); // milisegundos: permiten comparar el guardado con las reacciones
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes');
    }
};
