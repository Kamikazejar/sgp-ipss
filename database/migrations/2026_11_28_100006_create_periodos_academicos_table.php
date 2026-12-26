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
        // Nivel 0. Periodos académicos (año + trimestre, ej. T3-2026).
        // La solicitud se asocia al periodo cuya ventana de inscripción incluye la fecha de envío.
        Schema::create('periodos_academicos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('trimestre')->comment('1, 2 o 3');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->date('apertura_inscripcion');
            $table->date('cierre_inscripcion');
            $table->boolean('activo')->default(false)->comment('Solo la demostración (INSCRIPCION_ABIERTA_DEMO): recibe inscripciones si ningún periodo está en fecha');
            $table->timestamps();

            $table->unique(['anio', 'trimestre']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('periodos_academicos');
    }
};
