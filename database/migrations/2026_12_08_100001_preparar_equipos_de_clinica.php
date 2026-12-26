<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Equipos de la Clínica Tecnológica en el Taller de Integración (HU-03 E2, RF_13).
| - grupos_trabajo.carrera_id: un equipo es de una sola carrera; sus integrantes y la
|   numeración que da el sistema («Grupo 1», «Grupo 2»…) van por periodo y carrera.
| - inscritos.seccion admite vacío: la sección (el «51» de «T3-26-(51)-TALLER DE
|   INTEGRACIÓN PROFESIONAL») la asigna Coordinación o Dirección después de formar el equipo.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grupos_trabajo', function (Blueprint $table) {
            $table->foreignId('carrera_id')->after('periodo_id')->constrained('carreras')->restrictOnDelete();
            $table->unique(['periodo_id', 'carrera_id', 'nombre']);
        });

        Schema::table('inscritos', function (Blueprint $table) {
            $table->string('seccion')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('inscritos')->whereNull('seccion')->update(['seccion' => '']);

        Schema::table('inscritos', function (Blueprint $table) {
            $table->string('seccion')->nullable(false)->change();
        });

        Schema::table('grupos_trabajo', function (Blueprint $table) {
            $table->dropUnique(['periodo_id', 'carrera_id', 'nombre']);
            $table->dropConstrainedForeignId('carrera_id');
        });
    }
};
