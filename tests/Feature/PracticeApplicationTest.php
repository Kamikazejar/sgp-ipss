<?php

use App\Models\PracticeModality;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PracticeCatalogSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->seed(PracticeCatalogSeeder::class);
});

test('students can access practice modalities', function () {
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', 'student')->firstOrFail()->id
    );

    $this->actingAs($user)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertSee('Práctica Profesional Convencional')
        ->assertSee('Convalidación por Experiencia Profesional')
        ->assertSee('Convalidación por Emprendimiento')
        ->assertSee('Clínica Tecnológica');
});

test('students can select a valid modality', function (string $modality) {
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', 'student')->firstOrFail()->id
    );

    $this->actingAs($user)
        ->get(route('student.practices.create', [
            'modality' => $modality,
        ]))
        ->assertOk()
        ->assertViewHas('selected', $modality);

})->with([
    'conventional',
    'employment',
    'entrepreneurship',
    'clinic',
]);

test('invalid modalities are rejected', function () {
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', 'student')->firstOrFail()->id
    );

    $this->actingAs($user)
        ->from(route('student.practices.create'))
        ->get(route('student.practices.create', [
            'modality' => 'invalid',
        ]))
        ->assertSessionHasErrors('modality');
});

test('inactive modalities are hidden and cannot be selected', function () {
    PracticeModality::where('codigo', 'clinic')
        ->update(['activa' => false]);

    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', 'student')->firstOrFail()->id
    );

    $this->actingAs($user)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertDontSee('Clínica Tecnológica');

    $this->actingAs($user)
        ->from(route('student.practices.create'))
        ->get(route('student.practices.create', [
            'modality' => 'clinic',
        ]))
        ->assertSessionHasErrors('modality');
});

test('other roles cannot access practice registration', function (
    string $role
) {
    $user = User::factory()->create();

    $user->roles()->attach(
        Role::where('name', $role)->firstOrFail()->id
    );

    $this->actingAs($user)
        ->get(route('student.practices.create'))
        ->assertForbidden();

})->with([
    'coordinator',
    'director',
]);

test('guests cannot access practice registration', function () {
    $this->get(route('student.practices.create'))
        ->assertRedirect(route('login'));
});
