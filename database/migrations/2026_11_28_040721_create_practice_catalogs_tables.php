<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modalidades_practica', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 50)->unique();
            $table->string('nombre', 150);
            $table->unsignedSmallInteger('horas_requeridas')->nullable();
            $table->boolean('activa')->default(true);
        });

        Schema::create('estados_solicitud', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 50)->unique();
            $table->string('nombre', 100);
            $table->unsignedTinyInteger('orden');
            $table->boolean('es_final')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estados_solicitud');
        Schema::dropIfExists('modalidades_practica');
    }
};
