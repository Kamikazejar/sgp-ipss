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
        // Nivel 0. Usuarios del sistema.
        // Ingreso local con contraseña mientras INGRESO_LOCAL=true (config/sgp.php). microsoft_id
        // se completa cuando se habilite el ingreso con Microsoft 365 / Entra ID (ambos aceptan NULL).
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('microsoft_id')->nullable()->unique()->comment('OID de MS365 / Entra ID');
            $table->string('password')->nullable()->comment('Solo para el ingreso local; NULL = sin contraseña local');
            $table->string('email')->unique()->comment('Correo institucional');
            $table->string('nombre');
            $table->string('apellido_paterno')->nullable();
            $table->string('apellido_materno')->nullable();
            $table->boolean('activo')->default(true);
            $table->dateTime('ultimo_acceso')->nullable();
            $table->timestamps();
        });

        // Enlaces de "¿Olvidaste tu contraseña?" (solo con INGRESO_LOCAL=true, config/sgp.php).
        // Tabla de Laravel, fuera del DER, como sessions.
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        // Tabla requerida por Laravel con SESSION_DRIVER=database.
        // La columna se llama user_id porque Laravel la escribe con ese nombre fijo.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('usuarios');
    }
};
