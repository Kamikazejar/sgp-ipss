<?php

use App\Models\Usuario;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

/*
 * Interruptor INGRESO_LOCAL (config/sgp.php). Con true funciona todo lo que usa
 * contraseña (lo prueban los demás archivos de esta carpeta); aquí se prueba false,
 * que es como quedará la versión oficial con Microsoft.
 */

// Cada prueba arranca la aplicación de nuevo, así que el cambio no pasa a las demás.
beforeEach(function () {
    conIngresoLocal(false);
});

test('sin ingreso local no existen el registro ni la recuperación de contraseña', function () {
    foreach (['register', 'password.request', 'password.reset', 'password.confirm'] as $ruta) {
        expect(Route::has($ruta))->toBeFalse();
    }

    $this->get('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->get('/reset-password/cualquier-token')->assertNotFound();
});

test('sin ingreso local el login muestra el aviso y no el formulario', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Ingresa con tu cuenta institucional de Microsoft')
        ->assertDontSee('wire:submit="login"', false)
        ->assertDontSee('¿Olvidaste tu contraseña?')
        ->assertDontSee('Regístrate');
});

test('sin ingreso local no se puede ingresar con contraseña', function () {
    $usuario = Usuario::factory()->create();

    Volt::test('pages.auth.login')
        ->set('form.email', $usuario->email)
        ->set('form.password', 'password')
        ->call('login')
        ->assertStatus(404);

    $this->assertGuest();
});

test('sin ingreso local el perfil no ofrece cambiar la contraseña', function () {
    $usuario = Usuario::factory()->create();

    $this->actingAs($usuario)
        ->get('/profile')
        ->assertOk()
        ->assertDontSeeVolt('profile.update-password-form')
        ->assertDontSee('Cambiar contraseña');

    Volt::test('profile.update-password-form')
        ->set('current_password', 'password')
        ->set('password', 'nueva-clave')
        ->set('password_confirmation', 'nueva-clave')
        ->call('updatePassword')
        ->assertStatus(404);
});

test('las pantallas que no usan contraseña siguen funcionando', function () {
    $this->followingRedirects()->get('/')->assertOk()->assertDontSee('/register');
    $this->get('/dashboard')->assertRedirect(route('login'));
});
