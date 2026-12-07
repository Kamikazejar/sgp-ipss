<?php

use App\Models\Estudiante;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('users can access their authorized dashboard', function (
    string $roleName,
    string $routeName
) {
    $user = Usuario::factory()->create();

    $rol = Rol::where('nombre', $roleName)->firstOrFail();

    $user->roles()->attach($rol->id);

    // El panel del estudiante exige el perfil completo (segundo paso del registro).
    if ($roleName === 'estudiante') {
        Estudiante::factory()->create(['usuario_id' => $user->id]);
    }

    $this->actingAs($user)
        ->get(route($routeName))
        ->assertOk();

})->with([
    ['estudiante', 'student.dashboard'],
    ['coordinador', 'staff.dashboard'],
    ['director', 'staff.dashboard'],
    ['administrador', 'staff.dashboard'],
]);

test('users cannot access unauthorized dashboards', function (
    string $roleName,
    string $routeName
) {
    $user = Usuario::factory()->create();

    $rol = Rol::where('nombre', $roleName)->firstOrFail();

    $user->roles()->attach($rol->id);

    $this->actingAs($user)
        ->get(route($routeName))
        ->assertForbidden();

})->with([
    ['estudiante', 'staff.dashboard'],
    ['coordinador', 'student.dashboard'],
    ['director', 'student.dashboard'],
    // El administrador tiene todos los permisos, pero no es estudiante: no tiene ficha ni solicitudes.
    ['administrador', 'student.dashboard'],
]);

test('users without roles cannot access the dashboard', function () {
    $user = Usuario::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertForbidden();
});

test('guests cannot access protected dashboards', function (
    string $routeName
) {
    $this->get(route($routeName))
        ->assertRedirect(route('login'));

})->with([
    'student.dashboard',
    'staff.dashboard',
]);

test('users are redirected according to their role', function (
    string $roleName,
    string $routeName
) {
    $user = Usuario::factory()->create();

    $rol = Rol::where('nombre', $roleName)->firstOrFail();

    $user->roles()->attach($rol->id);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route($routeName));

})->with([
    ['estudiante', 'student.dashboard'],
    ['coordinador', 'staff.dashboard'],
    ['director', 'staff.dashboard'],
    ['administrador', 'staff.dashboard'],
]);
