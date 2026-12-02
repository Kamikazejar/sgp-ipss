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
        // Nivel 3. Supervisores de cada centro de práctica.
        Schema::create('supervisores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('centro_practica_id')->constrained('centros_practica')->restrictOnDelete();
            $table->string('rut', 12);
            $table->string('nombre');
            $table->string('cargo');
            $table->string('departamento')->comment('Departamento o área');
            $table->string('email');
            $table->string('telefono', 20);
            $table->string('celular', 20)->nullable();
            // Un supervisor con historial no se borra: se desactiva.
            $table->boolean('activo')->default(true);
            $table->timestamps();

            // Un registro por persona y empresa: si cambia de empresa se crea uno nuevo
            // y las solicitudes antiguas siguen mostrando la empresa correcta.
            $table->unique(['centro_practica_id', 'rut']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supervisores');
    }
};
