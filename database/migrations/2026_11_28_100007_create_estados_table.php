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
        // Nivel 0. Estados por los que pasa una solicitud.
        Schema::create('estados', function (Blueprint $table) {
            $table->id();
            $table->string('codigo')->unique()->comment('pendiente_validacion, en_revision, requiere_correccion, aprobada, rechazada');
            $table->string('nombre');
            $table->unsignedTinyInteger('orden')->comment('Posición en la línea de tiempo');
            $table->boolean('es_final')->default(false)->comment('aprobada/rechazada: fin de los cambios');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('estados');
    }
};
