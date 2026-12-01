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
        // Su única FK apunta a usuarios, que se crea antes (0001_01_01_000000).
        Schema::create('tipos_documentos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique()->comment('ficha_inscripcion, cert_antiguedad, cert_cotizaciones, rtm_inicial, inicio_actividades_sii...');
            $table->string('nombre');
            $table->string('extension_permitida')->default('pdf')->comment('Lo que sube el estudiante: solo .pdf');
            $table->unsignedInteger('tamano_max_kb')->comment('10240 = 10 MB');
            $table->boolean('generado_por_sistema')->default(false)->comment('carta, comprobante');
            // Plantilla descargable (Word) que la coordinación reemplaza desde la plataforma.
            // Se guarda en el disco privado y se descarga por una ruta autenticada.
            $table->string('plantilla_ruta')->nullable()->comment('NULL = sin plantilla (ej. certificados externos)');
            $table->string('plantilla_nombre')->nullable()->comment('Nombre con que se descarga');
            $table->timestamp('plantilla_actualizada_en')->nullable();
            $table->foreignId('plantilla_actualizada_por')->nullable()->constrained('usuarios')->nullOnDelete();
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
