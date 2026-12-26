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
        // Nivel 6. Seguro escolar (uno por solicitud) y su carta de presentación.
        Schema::create('seguros_escolares', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->unique()->constrained('solicitudes')->restrictOnDelete();
            $table->foreignId('documento_id')->unique()->comment('La carta, guardada como página HTML')->constrained('documentos')->restrictOnDelete();
            $table->string('numero_carta')->unique();
            $table->dateTime('emitido_en');
            $table->string('estado_envio')->default('pendiente')->comment('pendiente, enviado, error');
            $table->dateTime('enviado_en')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('seguros_escolares');
    }
};
