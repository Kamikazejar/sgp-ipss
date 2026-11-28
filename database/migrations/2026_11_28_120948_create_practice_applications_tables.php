<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_practica', function (Blueprint $table) {
            $table->id();

            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('modalidad_id')
                ->constrained('modalidades_practica')
                ->restrictOnDelete();

            $table->foreignId('estado_id')
                ->constrained('estados_solicitud')
                ->restrictOnDelete();

            $table->string('nombre_estudiante', 150);
            $table->string('rut_estudiante', 12);
            $table->string('correo_estudiante', 255);
            $table->string('carrera', 150);
            $table->string('periodo_academico', 50);
            $table->string('telefono', 25);
            $table->string('direccion', 255);
            $table->string('comuna', 100);

            $table->timestamp('fecha_envio')->nullable();

            $table->timestamps();
        });

        Schema::create('antecedentes_practica', function (Blueprint $table) {
            $table->id();

            $table->foreignId('solicitud_id')
                ->unique()
                ->constrained('solicitudes_practica')
                ->cascadeOnDelete();

            // Datos de la empresa o centro de práctica

            $table->string('empresa_nombre', 200)->nullable();
            $table->string('empresa_rut', 12)->nullable();
            $table->string('empresa_giro', 200)->nullable();
            $table->string('empresa_direccion', 255)->nullable();
            $table->string('empresa_region', 100)->nullable();
            $table->string('empresa_comuna', 100)->nullable();
            $table->string('empresa_telefono', 25)->nullable();

            // Datos del supervisor

            $table->string('supervisor_nombre', 150)->nullable();
            $table->string('supervisor_cargo', 150)->nullable();
            $table->string('supervisor_departamento', 150)->nullable();
            $table->string('supervisor_telefono', 25)->nullable();
            $table->string('supervisor_celular', 25)->nullable();
            $table->string('supervisor_correo', 255)->nullable();

            // Antecedentes de la práctica o actividad laboral

            $table->string('cargo_practicante', 150)->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_termino')->nullable();
            $table->boolean('contrato_indefinido')->default(false);
            $table->string('horario', 255)->nullable();
            $table->text('funciones')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('antecedentes_practica');
        Schema::dropIfExists('solicitudes_practica');
    }
};
