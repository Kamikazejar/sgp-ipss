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
        // Nivel 5. Inscripción en el Taller de Integración (una por solicitud).
        Schema::create('inscritos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->unique()->constrained('solicitudes')->restrictOnDelete();
            // NULL en el Taller individual y mientras no tenga equipo. Si se disuelve el grupo,
            // el inscrito queda sin grupo.
            $table->foreignId('grupo_id')->nullable()->constrained('grupos_trabajo')->nullOnDelete();
            $table->string('seccion');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inscritos');
    }
};
