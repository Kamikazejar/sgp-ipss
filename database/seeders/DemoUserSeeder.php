<?php

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $password = $this->command->secret(
            'Ingresa una contraseña para las cuentas de demostración'
        );

        if (strlen($password ?? '') < 8) {
            $this->command->error(
                'La contraseña debe tener al menos 8 caracteres.'
            );

            return;
        }

        $users = [
            [
                'nombre' => 'Coordinación de Prueba',
                'email' => 'coordinacion.prueba@ipss.cl',
                'rol' => 'coordinador',
            ],
            [
                'nombre' => 'Dirección de Prueba',
                'email' => 'direccion.prueba@ipss.cl',
                'rol' => 'director',
            ],
        ];

        DB::transaction(function () use ($users, $password) {
            foreach ($users as $data) {
                $rol = Rol::where('nombre', $data['rol'])
                    ->firstOrFail();

                $usuario = Usuario::firstOrCreate(
                    ['email' => $data['email']],
                    [
                        'nombre' => $data['nombre'],
                        'password' => Hash::make($password),
                    ]
                );

                $usuario->roles()->syncWithoutDetaching([
                    $rol->id,
                ]);
            }
        });
    }
}
