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
        // Nivel 0. Periodos académicos (año + semestre).
        Schema::create('periodos_academicos', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('anio');
            $table->unsignedTinyInteger('semestre');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->date('cierre_inscripcion');
            $table->boolean('activo')->default(false)->comment('Periodo en curso');
            $table->timestamps();

            $table->unique(['anio', 'semestre']);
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
