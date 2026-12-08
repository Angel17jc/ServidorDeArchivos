<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reacción 1: registro de auditoría escrito por el listener RegistrarAuditoria
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->uuid('evento_id')->unique(); // un registro por evento: si la cola reintenta, no se duplica
            $table->string('evento', 40);
            $table->foreignId('solicitud_id')->constrained('solicitudes');
            $table->string('correlation_id', 100)->index();
            $table->string('accion', 40);
            $table->json('datos');
            $table->timestamp('solicitud_guardada_en', 3);
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auditorias');
    }
};
