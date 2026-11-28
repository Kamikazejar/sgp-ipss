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
        // Nivel 0. Tipos de documento que se pueden subir o generar.
        Schema::create('tipos_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique()->comment('ficha_firmada, cert_antiguedad, rtm_inicial, comprobante_360hrs...');
            $table->string('nombre');
            $table->string('extension_permitida')->default('pdf')->comment('Solo .pdf');
            $table->unsignedInteger('tamano_max_kb');
            $table->boolean('generado_por_sistema')->default(false)->comment('carta, comprobante');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tipos_documentos');
    }
};
