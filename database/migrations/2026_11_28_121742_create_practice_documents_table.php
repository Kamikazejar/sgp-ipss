<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documentos_solicitud', function (Blueprint $table) {
            $table->id();

            $table->foreignId('solicitud_id')
                ->constrained('solicitudes_practica')
                ->cascadeOnDelete();

            $table->string('tipo', 100);
            $table->string('nombre_original', 255);
            $table->string('ruta', 500);
            $table->string('mime', 100);
            $table->unsignedBigInteger('tamano_bytes');

            $table->timestamps();

            $table->index(['solicitud_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documentos_solicitud');
    }
};
