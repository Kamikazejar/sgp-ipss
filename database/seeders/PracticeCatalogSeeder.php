<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PracticeCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $modalidades = [
            [
                'codigo' => 'conventional',
                'nombre' => 'Práctica Profesional Convencional',
                'horas_requeridas' => 360,
                'activa' => true,
            ],
            [
                'codigo' => 'employment',
                'nombre' => 'Convalidación por Experiencia Profesional',
                'horas_requeridas' => null,
                'activa' => true,
            ],
            [
                'codigo' => 'entrepreneurship',
                'nombre' => 'Convalidación por Emprendimiento',
                'horas_requeridas' => null,
                'activa' => true,
            ],
            [
                'codigo' => 'clinic',
                'nombre' => 'Clínica Tecnológica',
                'horas_requeridas' => null,
                'activa' => true,
            ],
        ];

        foreach ($modalidades as $modalidad) {
            DB::table('modalidades_practica')->updateOrInsert(
                ['codigo' => $modalidad['codigo']],
                $modalidad
            );
        }

        $estados = [
            [
                'codigo' => 'received',
                'nombre' => 'Recepcionado',
                'orden' => 1,
                'es_final' => false,
            ],
            [
                'codigo' => 'under_review',
                'nombre' => 'En revisión',
                'orden' => 2,
                'es_final' => false,
            ],
            [
                'codigo' => 'observed',
                'nombre' => 'Con observaciones',
                'orden' => 3,
                'es_final' => false,
            ],
            [
                'codigo' => 'preapproved',
                'nombre' => 'Preaprobado',
                'orden' => 4,
                'es_final' => false,
            ],
            [
                'codigo' => 'approved',
                'nombre' => 'Aprobado',
                'orden' => 5,
                'es_final' => true,
            ],
            [
                'codigo' => 'rejected',
                'nombre' => 'Rechazado',
                'orden' => 6,
                'es_final' => true,
            ],
        ];

        foreach ($estados as $estado) {
            DB::table('estados_solicitud')->updateOrInsert(
                ['codigo' => $estado['codigo']],
                $estado
            );
        }
    }
}
