<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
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
                'name' => 'Coordinación de Prueba',
                'email' => 'coordinacion.prueba@ipss.cl',
                'role' => 'coordinator',
            ],
            [
                'name' => 'Dirección de Prueba',
                'email' => 'direccion.prueba@ipss.cl',
                'role' => 'director',
            ],
        ];

        DB::transaction(function () use ($users, $password) {
            foreach ($users as $data) {
                $role = Role::where('name', $data['role'])
                    ->firstOrFail();

                $user = User::firstOrCreate(
                    ['email' => $data['email']],
                    [
                        'name' => $data['name'],
                        'password' => Hash::make($password),
                    ]
                );

                $user->roles()->syncWithoutDetaching([
                    $role->id,
                ]);
            }
        });
    }
}
