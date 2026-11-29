<?php

namespace Database\Seeders;

use App\Models\Carrera;
use Illuminate\Database\Seeder;

class CarreraSeeder extends Seeder
{
    public function run(): void
    {
        $carreras = [
            [
                'codigo' => '01',
                'nombre' => 'Ingeniería en Informática',
                'activa' => true,
            ],
        ];

        foreach ($carreras as $carrera) {
            Carrera::updateOrCreate(
                ['codigo' => $carrera['codigo']],
                ['nombre' => $carrera['nombre'], 'activa' => $carrera['activa']]
            );
        }
    }
}
