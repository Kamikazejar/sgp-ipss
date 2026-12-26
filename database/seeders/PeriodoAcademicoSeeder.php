<?php

namespace Database\Seeders;

use App\Models\PeriodoAcademico;
use Illuminate\Database\Seeder;

class PeriodoAcademicoSeeder extends Seeder
{
    /**
     * Periodo real T3-2026. Los siguientes periodos los registra la coordinación.
     */
    public function run(): void
    {
        PeriodoAcademico::updateOrCreate(
            ['anio' => 2026, 'trimestre' => 3],
            [
                'fecha_inicio' => '2026-10-05',
                'fecha_fin' => '2026-12-20',
                'apertura_inscripcion' => '2026-08-12',
                'cierre_inscripcion' => '2026-09-25',
                'activo' => true,
            ]
        );
    }
}
