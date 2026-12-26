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
                'nombre' => Rol::ESTUDIANTE,
                'descripcion' => 'Estudiante',
            ],
            [
                'nombre' => Rol::COORDINADOR,
                'descripcion' => 'Coordinación académica',
            ],
            [
                'nombre' => Rol::DIRECTOR,
                'descripcion' => 'Dirección de carrera',
            ],
            [
                'nombre' => Rol::ADMINISTRADOR,
                'descripcion' => 'Administración del sistema',
            ],
        ];

        foreach ($roles as $rol) {
            Rol::updateOrCreate(
                ['nombre' => $rol['nombre']],
                ['descripcion' => $rol['descripcion']]
            );
        }

        // Los permisos se marcan a los roles, así que van justo después.
        $this->call(PermisoSeeder::class);
    }
}
