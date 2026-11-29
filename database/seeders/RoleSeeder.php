<?php

namespace Database\Seeders;

use App\Models\Rol;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'nombre' => 'estudiante',
                'descripcion' => 'Estudiante',
            ],
            [
                'nombre' => 'coordinador',
                'descripcion' => 'Coordinación académica',
            ],
            [
                'nombre' => 'director',
                'descripcion' => 'Dirección de carrera',
            ],
        ];

        foreach ($roles as $rol) {
            Rol::updateOrCreate(
                ['nombre' => $rol['nombre']],
                ['descripcion' => $rol['descripcion']]
            );
        }
    }
}
