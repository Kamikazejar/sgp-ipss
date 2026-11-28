<?php

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('users can access their authorized dashboard', function (
    string $roleName,
    string $routeName
) {
    $user = User::factory()->create();

    $role = Role::where('name', $roleName)->firstOrFail();

    $user->roles()->attach($role->id);

    $this->actingAs($user)
        ->get(route($routeName))
        ->assertOk();

})->with([
    ['student', 'student.dashboard'],
    ['coordinator', 'coordinator.dashboard'],
    ['director', 'director.dashboard'],
]);

test('users cannot access unauthorized dashboards', function (
    string $roleName,
    string $routeName
) {
    $user = User::factory()->create();

    $role = Role::where('name', $roleName)->firstOrFail();

    $user->roles()->attach($role->id);

    $this->actingAs($user)
        ->get(route($routeName))
        ->assertForbidden();

})->with([
    ['student', 'coordinator.dashboard'],
    ['student', 'director.dashboard'],
    ['coordinator', 'student.dashboard'],
    ['coordinator', 'director.dashboard'],
    ['director', 'student.dashboard'],
    ['director', 'coordinator.dashboard'],
]);

test('users without roles cannot access the dashboard', function () {
    $user = User::factory()->create();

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
    $user = User::factory()->create();

    $role = Role::where('name', $roleName)->firstOrFail();

    $user->roles()->attach($role->id);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route($routeName));

})->with([
    ['student', 'student.dashboard'],
    ['coordinator', 'coordinator.dashboard'],
    ['director', 'director.dashboard'],
]);
