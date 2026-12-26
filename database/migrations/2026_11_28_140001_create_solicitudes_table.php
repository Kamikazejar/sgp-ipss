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
        // Nivel 4. Solicitud de práctica (el "expediente" del estudiante).
        // El estado actual NO se guarda aquí: es el último registro de historial_estados.
        Schema::create('solicitudes', function (Blueprint $table) {
            $table->id();
            $table->string('folio')->unique()->comment('N° de solicitud visible');
            $table->foreignId('estudiante_id')->constrained('estudiantes')->restrictOnDelete();
            $table->foreignId('periodo_id')->constrained('periodos_academicos')->restrictOnDelete();
            $table->foreignId('modalidad_id')->constrained('modalidades')->restrictOnDelete();
            // NULL cuando la modalidad no requiere centro de práctica.
            $table->foreignId('supervisor_id')->nullable()->constrained('supervisores')->restrictOnDelete();
            // Empresa asociada. Con supervisor, el código la copia del supervisor.
            // NULL = sin empresa (clinica) o emprendimiento independiente.
            $table->foreignId('centro_practica_id')->nullable()->constrained('centros_practica')->restrictOnDelete();
            $table->string('cargo')->nullable()->comment('Cargo del estudiante; NULL en clinica');
            $table->string('horario')->nullable()->comment('Horario de trabajo; NULL en clinica');
            $table->boolean('contrato_indefinido')->default(false)->comment('Solo convalidacion_experiencia; las fechas de práctica igual son obligatorias');
            $table->text('descripcion_funciones')->nullable();
            $table->date('fecha_inicio_practica');
            $table->date('fecha_termino_practica');
            $table->unsignedSmallInteger('horas_comprometidas')->nullable()->comment('NULL = no aplica (clinica)');
            $table->boolean('titulo_intermedio')->default(false)->comment('Solo Ingeniería desde 1.er año');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes');
    }
};
