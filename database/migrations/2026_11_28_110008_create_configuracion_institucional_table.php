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
        // Nivel 1. Parámetros institucionales en formato clave / valor.
        Schema::create('configuracion_institucional', function (Blueprint $table) {
            $table->id();
            $table->string('clave')->unique()->comment('nombre_institucion, logo, firmante_1_firma, eva_url... (ConfiguracionInstitucional::CLAVES) y carta_area_carrera_{codigo}');
            $table->text('valor')->nullable()->comment('NULL = aún no configurado (ej. logo sin subir)');
            $table->string('tipo_valor')->comment('texto, imagen');
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('configuracion_institucional');
    }
};
