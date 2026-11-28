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
        // Nivel 2. Empresas donde se realiza la práctica convencional.
        Schema::create('centros_practica', function (Blueprint $table) {
            $table->id();
            $table->string('rut_empresa', 12)->unique();
            $table->string('razon_social');
            $table->string('giro');
            $table->string('direccion');
            $table->foreignId('comuna_id')->constrained('comunas')->restrictOnDelete();
            $table->string('telefono', 20);
            $table->string('email');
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
