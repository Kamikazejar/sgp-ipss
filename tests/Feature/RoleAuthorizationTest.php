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
    ['coordinador', 'coordinator.dashboard'],
    ['director', 'director.dashboard'],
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
    ['estudiante', 'coordinator.dashboard'],
    ['estudiante', 'director.dashboard'],
    ['coordinador', 'student.dashboard'],
    ['coordinador', 'director.dashboard'],
    ['director', 'student.dashboard'],
    ['director', 'coordinator.dashboard'],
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
    'coordinator.dashboard',
    'director.dashboard',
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
    ['coordinador', 'coordinator.dashboard'],
    ['director', 'director.dashboard'],
]);
