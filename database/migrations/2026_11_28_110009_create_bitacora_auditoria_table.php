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
        // Nivel 1. Bitácora de auditoría. Sus registros nunca se editan: solo created_at.
        Schema::create('bitacora_auditoria', function (Blueprint $table) {
            $table->id();
            // NULL = acción sin una persona en sesión (un comando en el servidor, como sgp:admin).
            // Restrict: los usuarios no se borran.
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('accion')->comment('ej. cambiar_estado_solicitud, crear_periodo...');
            $table->string('entidad')->nullable()->comment('Tabla afectada');
            // Sin FK: puede apuntar a un registro de cualquier tabla (la indica "entidad").
            $table->unsignedBigInteger('registro_id')->nullable();
            $table->string('ip', 50)->nullable();
            $table->text('user_agent')->nullable()->comment('Navegador / SO / dispositivo');
            $table->json('detalle')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entidad', 'registro_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bitacora_auditoria');
    }
};
