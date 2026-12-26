<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| solicitudes.horario ya no se usa: el formulario de inscripción dejó de pedir el horario de
| trabajo (HU-01, 2026-12-07) y el DER no lo tiene. Se quita con una migración nueva, y no
| editando create_solicitudes, para que también desaparezca de las bases ya creadas con
| `php artisan migrate`. Volver atrás crea la columna de nuevo, vacía: lo que tenía se pierde.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->dropColumn('horario');
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes', function (Blueprint $table) {
            $table->string('horario')->nullable()->after('cargo')->comment('Horario de trabajo; NULL en clinica');
        });
    }
};
