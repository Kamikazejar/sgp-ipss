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
        // Nivel 2. Empresas: la de la práctica convencional, el empleador de la convalidación por
        // experiencia y la del emprendimiento, si tiene.
        // Solo se identifica la empresa: el detalle (giro, dirección, teléfonos) viene en la
        // ficha de inscripción en PDF que firma el empleador.
        Schema::create('centros_practica', function (Blueprint $table) {
            $table->id();
            $table->string('rut_empresa', 12)->unique();
            $table->string('razon_social');
            // Un centro con historial no se borra: se desactiva.
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('centros_practica');
    }
};
