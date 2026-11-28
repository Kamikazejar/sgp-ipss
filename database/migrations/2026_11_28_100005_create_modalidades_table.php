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
            $table->string('codigo')->unique()->comment('convencional, convalidacion, clinica');
            $table->string('nombre');
            $table->unsignedSmallInteger('horas_requeridas')->comment('360 en convencional');
            $table->boolean('requiere_centro')->default(false)->comment('Solo convencional');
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
