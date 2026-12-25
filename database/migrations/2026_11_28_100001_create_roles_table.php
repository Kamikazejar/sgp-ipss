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
        // Nivel 0. Roles del sistema (RBAC).
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique()->comment('estudiante, coordinador, director, administrador y los roles creados en «Roles»');
            $table->string('descripcion');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
