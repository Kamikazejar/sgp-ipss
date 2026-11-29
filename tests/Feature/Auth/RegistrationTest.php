<?php

namespace Tests\Feature\Auth;

use App\Models\Usuario;
use Database\Seeders\RoleSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response
        ->assertOk()
        ->assertSeeVolt('pages.auth.register');
});

test('students can register with institutional email', function () {
    $component = Volt::test('pages.auth.register')
        ->set('name', 'Estudiante Prueba')
        ->set('email', 'prueba@estudiante.ipss.cl')
        ->set('password', 'password')
        ->set('password_confirmation', 'password');

    $component->call('register');

    $component
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = Usuario::where(
        'email',
        'prueba@estudiante.ipss.cl'
    )->firstOrFail();

    expect($user->roles()->pluck('roles.nombre')->all())
        ->toBe(['estudiante']);
});

test('registration rejects unauthorized email domains', function (string $email) {
    Volt::test('pages.auth.register')
        ->set('name', 'Usuario Prueba')
        ->set('email', $email)
        ->set('password', 'password')
        ->set('password_confirmation', 'password')
        ->call('register')
        ->assertHasErrors(['email' => 'ends_with']);

    $this->assertGuest();

    $this->assertDatabaseMissing('usuarios', [
        'email' => $email,
    ]);
})->with([
    'prueba@gmail.com',
    'prueba@ipss.cl',
    'prueba@docente.ipss.cl',
]);
