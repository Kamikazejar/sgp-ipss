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
        // Nivel 6. Observaciones y motivos de rechazo del revisor, y respuestas del estudiante.
        Schema::create('observaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->restrictOnDelete();
            // NULL = observación sobre la solicitud completa, no sobre un documento.
            $table->foreignId('documento_id')->nullable()->constrained('documentos')->restrictOnDelete();
            $table->foreignId('usuario_id')->comment('Autor: el revisor, o el estudiante en su respuesta')->constrained('usuarios')->restrictOnDelete();
            $table->string('tipo')->comment('observacion, motivo_rechazo, respuesta_estudiante');
            $table->text('detalle');
            $table->boolean('resuelta')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('observaciones');
    }
};
