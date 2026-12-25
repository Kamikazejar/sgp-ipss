<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Nivel 5. Notificaciones al usuario. Son desechables (la auditoría está en la
        // bitácora), por eso usan cascade.
        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->comment('Destinatario')->constrained('usuarios')->cascadeOnDelete();
            // NULL = aviso general, no asociado a una solicitud.
            $table->foreignId('solicitud_id')->nullable()->constrained('solicitudes')->cascadeOnDelete();
            $table->string('tipo')->comment('cambio_estado, observacion, respuesta_estudiante, recordatorio_rtm');
            $table->string('asunto');
            $table->text('mensaje');
            $table->string('canal')->comment('plataforma, correo');
            $table->string('estado_envio')->default('pendiente')->comment('pendiente, enviado, error');
            $table->dateTime('enviada_en')->nullable();
            $table->dateTime('leida_en')->nullable();
            $table->dateTime('programada_para')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notificaciones');
    }
};
