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
        // Nivel 1. Datos académicos del usuario que es estudiante (1 a 1 con usuarios).
        // Va después de comunas (110004) porque guarda el domicilio del estudiante.
        Schema::create('estudiantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->restrictOnDelete();
            $table->foreignId('carrera_id')->constrained('carreras')->restrictOnDelete();
            $table->string('rut', 12)->unique();
            $table->string('telefono', 20);
            $table->string('direccion')->comment('Domicilio del estudiante');
            $table->foreignId('comuna_id')->constrained('comunas')->restrictOnDelete();
            $table->unsignedSmallInteger('anio_ingreso');
            $table->boolean('trabaja_en_area')->default(false);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('estudiantes');
    }
};
