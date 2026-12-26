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
        // Nivel 1. Documentos que exige cada modalidad (requisitos documentales).
        Schema::create('modalidad_tipo_documento', function (Blueprint $table) {
            $table->foreignId('modalidad_id')->constrained('modalidades')->cascadeOnDelete();
            $table->foreignId('tipo_documento_id')->constrained('tipos_documentos')->cascadeOnDelete();
            $table->boolean('obligatorio')->default(true);
            $table->string('grupo_alternativo')->nullable()->comment('Mismo valor = basta con entregar uno');
            $table->unsignedTinyInteger('orden');
            // El mismo documento puede llevar distinta instrucción según la modalidad
            // (ej. ficha: sin firma en clinica, firmada por el empleador en convencional).
            $table->text('instrucciones')->nullable();

            $table->primary(['modalidad_id', 'tipo_documento_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('modalidad_tipo_documento');
    }
};
