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
        // Nivel 5. Documentos de cada solicitud, con control de versiones.
        // Todo es restrict: borrar una fila dejaría el archivo huérfano en el disco,
        // así que cualquier borrado debe pasar por la aplicación.
        Schema::create('documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes')->restrictOnDelete();
            $table->foreignId('tipo_documento_id')->constrained('tipos_documentos')->restrictOnDelete();
            // NULL = generado por el sistema (la carta de presentación).
            $table->foreignId('subido_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            // Autorreferencia: versión que este documento reemplaza. UNIQUE = cada versión
            // se reemplaza una sola vez (cadena lineal de versiones).
            $table->foreignId('documento_anterior_id')->nullable()->unique()->constrained('documentos')->restrictOnDelete();
            $table->string('nombre_original');
            $table->string('ruta_almacenamiento')->comment('Ruta en el disco privado');
            $table->string('mime_type', 100);
            $table->unsignedInteger('tamano_kb');
            $table->char('hash_sha256', 64)->comment('Integridad del archivo');
            $table->string('estado_revision')->default('pendiente')->comment('pendiente, aprobado, rechazado');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documentos');
    }
};
