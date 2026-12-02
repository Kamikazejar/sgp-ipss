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
        // Nivel 0. Modalidades de práctica y lo que exige cada una.
        Schema::create('modalidades', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique()->comment('clinica, convencional, convalidacion_experiencia, convalidacion_emprendimiento');
            $table->string('nombre');
            $table->text('descripcion')->nullable()->comment('Requisitos que se muestran al estudiante al elegir');
            $table->unsignedSmallInteger('horas_requeridas')->nullable()->comment('360 en convencional y convalidaciones; NULL = no aplica (clinica)');
            $table->boolean('requiere_centro')->default(false)->comment('Empresa + supervisor obligatorios: convencional y convalidacion_experiencia');
            $table->boolean('requiere_funciones')->default(false)->comment('false en clinica');
            $table->boolean('requiere_seguro')->default(false)->comment('Solo convencional');
            $table->string('modalidad_taller')->comment('individual, grupal');
            $table->boolean('activa')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modalidades');
    }
};
