<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Ficha básica de estudiante (HU-05): Coordinación sube la lista de estudiantes del trimestre
| y el sistema crea la cuenta de quienes no están registrados, solo con RUT, nombre, correo y
| carrera, para inscribirlos de oficio en el Taller de Integración. Teléfono, dirección, comuna
| y año de ingreso los completa el estudiante al entrar por primera vez («Completar perfil»):
| mientras falten, su perfil cuenta como incompleto (Estudiante::perfilCompleto).
*/
return new class extends Migration
{
    private const COLUMNAS = ['telefono', 'direccion', 'comuna_id', 'anio_ingreso'];

    public function up(): void
    {
        Schema::table('estudiantes', function (Blueprint $table) {
            $table->string('telefono', 20)->nullable()->change();
            $table->string('direccion')->nullable()->comment('Domicilio del estudiante')->change();
            $table->foreignId('comuna_id')->nullable()->change();
            $table->unsignedSmallInteger('anio_ingreso')->nullable()->change();
        });
    }

    /** Solo se puede volver atrás si no queda ninguna ficha básica sin completar. */
    public function down(): void
    {
        $incompletas = DB::table('estudiantes')->where(function ($consulta) {
            foreach (self::COLUMNAS as $columna) {
                $consulta->orWhereNull($columna);
            }
        })->count();

        if ($incompletas > 0) {
            throw new RuntimeException("Hay {$incompletas} fichas de estudiante sin completar: complétalas o bórralas antes de revertir.");
        }

        Schema::table('estudiantes', function (Blueprint $table) {
            $table->string('telefono', 20)->nullable(false)->change();
            $table->string('direccion')->nullable(false)->comment('Domicilio del estudiante')->change();
            $table->foreignId('comuna_id')->nullable(false)->change();
            $table->unsignedSmallInteger('anio_ingreso')->nullable(false)->change();
        });
    }
};
