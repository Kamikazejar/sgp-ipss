<?php

use App\Models\Estudiante;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\RoleSeeder;
use Livewire\Volt\Volt;

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response
        ->assertOk()
        ->assertSeeVolt('pages.auth.login');
});

test('users can authenticate using the login screen', function () {
    $user = Usuario::factory()->create();

    $component = Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'password');

    $component->call('login');

    $component
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
});

test('users can not authenticate with invalid password', function () {
    $user = Usuario::factory()->create();

    $component = Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'wrong-password');

    $component->call('login');

    $component
        ->assertHasErrors()
        ->assertNoRedirect();

    $this->assertGuest();
});

test('navigation menu can be rendered', function () {
    $this->seed(RoleSeeder::class);

    $user = Usuario::factory()->create();

    $rol = Rol::where('nombre', 'estudiante')->firstOrFail();

    $user->roles()->attach($rol->id);

    Estudiante::factory()->create(['usuario_id' => $user->id]);

    $this->actingAs($user);

    $response = $this->get('/dashboard/estudiante');

    $response
        ->assertOk()
        ->assertSeeVolt('layout.navigation');
});

test('users can logout', function () {
    $user = Usuario::factory()->create();

    $this->actingAs($user);

    $component = Volt::test('layout.navigation');

    $component->call('logout');

    $component
        ->assertHasNoErrors()
        ->assertRedirect('/');

    $this->assertGuest();
});

test('a deactivated account cannot log in even with the right password', function () {
    $user = Usuario::factory()->inactivo()->create();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertHasErrors('form.email')
        ->assertSee('Esta cuenta está desactivada')
        ->assertNoRedirect();

    $this->assertGuest();
});

test('a wrong password on a deactivated account gets the generic message', function () {
    // El aviso de cuenta desactivada aparece solo con la contraseña correcta.
    $user = Usuario::factory()->inactivo()->create();

    Volt::test('pages.auth.login')
        ->set('form.email', $user->email)
        ->set('form.password', 'wrong-password')
        ->call('login')
        ->assertSee('El correo o la contraseña no son correctos.')
        ->assertDontSee('desactivada');

    $this->assertGuest();
});

test('an open session ends on the next request after the account is deactivated', function () {
    $user = Usuario::factory()->create();

    $this->actingAs($user)->get('/profile')->assertOk();

    $user->update(['activo' => false]);

    $this->get('/profile')
        ->assertRedirect(route('login'))
        ->assertSessionHas('cuenta_desactivada');

    $this->assertGuest();

    $this->get(route('login'))->assertSee('Esta cuenta está desactivada');
});

test('the login screen is in Spanish and has no remember me option', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Correo institucional')
        ->assertSee('Ingresar')
        ->assertSee('¿Olvidaste tu contraseña?')
        ->assertDontSee('Remember me');
});
