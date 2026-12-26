<?php

namespace Database\Seeders;

use App\Models\Carrera;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\ContrasenaConsola;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cuentas de demostración de coordinación, dirección y administración, todas con
 * la misma contraseña. Si se vuelve a ejecutar, les pone la contraseña nueva:
 * sirve cuando se olvida o cuando no funciona.
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $password = ContrasenaConsola::pedir(
            $this->command,
            'Ingresa una contraseña para las cuentas de demostración (mínimo 8 caracteres)'
        );

        if ($password === null) {
            return;
        }

        // 'a_cargo': queda a cargo de Ingeniería en Informática (responsables_carrera),
        // porque director y coordinador solo ven las solicitudes de sus carreras.
        // El administrador no tiene carreras: como soporte, ve todas.
        $users = [
            [
                'nombre' => 'Coordinación de Prueba',
                'email' => 'coordinacion.prueba@ipss.cl',
                'rol' => Rol::COORDINADOR,
                'a_cargo' => true,
            ],
            [
                'nombre' => 'Dirección de Prueba',
                'email' => 'direccion.prueba@ipss.cl',
                'rol' => Rol::DIRECTOR,
                'a_cargo' => true,
            ],
            [
                'nombre' => 'Administración de Prueba',
                'email' => 'administracion.prueba@ipss.cl',
                'rol' => Rol::ADMINISTRADOR,
                'a_cargo' => false,
            ],
        ];

        $carrera = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();

        DB::transaction(function () use ($users, $password, $carrera) {
            foreach ($users as $data) {
                $rol = Rol::where('nombre', $data['rol'])
                    ->firstOrFail();

                // Si la cuenta ya existe, se le pone la contraseña nueva y se reactiva.
                $usuario = Usuario::updateOrCreate(
                    ['email' => $data['email']],
                    [
                        'nombre' => $data['nombre'],
                        'password' => Hash::make($password),
                        'activo' => true,
                    ]
                );

                $usuario->roles()->syncWithoutDetaching([
                    $rol->id,
                ]);

                if ($data['a_cargo']) {
                    $usuario->carrerasACargo()->syncWithoutDetaching([
                        $carrera->id => ['cargo' => $data['rol']],
                    ]);
                }
            }
        });

        $this->command->info('Listo. Estas cuentas ingresan con la contraseña que escribiste:');

        foreach ($users as $data) {
            $this->command->line('  - '.$data['email']);
        }
    }
}
