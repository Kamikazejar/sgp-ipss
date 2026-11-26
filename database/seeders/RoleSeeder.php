<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            [
                'name' => 'student',
                'description' => 'Estudiante',
            ],
            [
                'name' => 'coordinator',
                'description' => 'Coordinación académica',
            ],
            [
                'name' => 'director',
                'description' => 'Dirección de carrera',
            ],
        ];

        foreach ($roles as $role) {
            Role::updateOrCreate(
                ['name' => $role['name']],
                ['description' => $role['description']]
            );
        }
    }
}
