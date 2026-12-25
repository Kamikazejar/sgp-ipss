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
            $table->string('codigo')->unique()->comment('Los del formulario oficial (ej. ficha_inscripcion, rtm_inicial), carta_presentacion y los agregados en «Plantillas»');
            $table->string('nombre');
            $table->string('extension_permitida')->default('pdf')->comment('pdf en lo que sube el estudiante; html solo en la carta que genera el sistema');
            $table->unsignedInteger('tamano_max_kb')->comment('10240 = 10 MB');
            $table->boolean('generado_por_sistema')->default(false)->comment('true solo en carta_presentacion');
            // Plantilla descargable (Word, Excel o PDF) que se reemplaza en «Plantillas» (plantillas.gestionar).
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
