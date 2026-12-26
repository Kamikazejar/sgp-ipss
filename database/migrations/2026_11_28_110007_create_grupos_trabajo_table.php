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
        // Nivel 1. Grupos de trabajo del Taller de Integración (modalidad grupal).
        Schema::create('grupos_trabajo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('periodo_id')->constrained('periodos_academicos')->restrictOnDelete();
            $table->string('nombre');
            $table->string('estado')->default('en_formacion')->comment('en_formacion, confirmado');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('grupos_trabajo');
    }
};
