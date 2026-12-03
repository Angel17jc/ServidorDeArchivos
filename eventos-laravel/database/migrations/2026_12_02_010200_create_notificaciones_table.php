<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Reacción 2: notificación simulada registrada por el listener NotificarResponsable (no se envía nada real)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id();
            $table->uuid('evento_id')->unique();
            $table->foreignId('solicitud_id')->constrained('solicitudes');
            $table->string('correlation_id', 100)->index();
            $table->string('destinatario', 120);
            $table->string('canal', 40);
            $table->string('asunto', 160);
            $table->text('mensaje');
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
