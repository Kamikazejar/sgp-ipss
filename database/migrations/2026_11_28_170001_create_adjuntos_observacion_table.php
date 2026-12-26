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
        // Nivel 7. Archivos que el revisor adjunta a una observación (evidencia de lo que
        // pide corregir). Son opcionales: una observación puede no tener ninguno.
        // Restrict, igual que documentos: borrar la fila dejaría el archivo huérfano en el disco.
        Schema::create('adjuntos_observacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('observacion_id')->constrained('observaciones')->restrictOnDelete();
            $table->string('nombre_original');
            $table->string('ruta_almacenamiento')->comment('Ruta en el disco privado');
            $table->string('mime_type', 100)->comment('application/pdf, image/jpeg, image/png');
            $table->unsignedInteger('tamano_kb');
            $table->char('hash_sha256', 64)->comment('Integridad del archivo');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('adjuntos_observacion');
    }
};
