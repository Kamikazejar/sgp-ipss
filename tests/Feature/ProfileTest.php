<?php

use App\Models\Usuario;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, CarreraSeeder::class]);
});

test('la página de perfil se muestra para cada rol', function (string $rol) {
    // El estudiante, con su ficha completa, que es el caso real que se caía.
    $usuario = $rol === 'estudiante' ? crearEstudiante()->usuario : usuarioConRol($rol);

    $this->actingAs($usuario)
        ->get('/profile')
        ->assertOk()
        ->assertSee('Mi perfil')
        ->assertSee($usuario->nombre)
        ->assertSee($usuario->apellido_paterno)
        ->assertSee($usuario->apellido_materno)
        ->assertSee($usuario->email);
})->with(['estudiante', 'coordinador', 'director']);

test('los datos personales son solo de lectura', function () {
    // Con Microsoft (Entra ID) vendrán de la cuenta institucional.
    $this->actingAs(Usuario::factory()->create())
        ->get('/profile')
        ->assertOk()
        ->assertSee('no se pueden modificar aquí')
        ->assertDontSeeVolt('profile.update-profile-information-form')
        ->assertDontSee('wire:model="nombre"', false)
        ->assertDontSee('Guardar cambios');
});

test('la página de perfil funciona sin apellidos', function () {
    // El registro solo pide el nombre, así que los apellidos quedan en NULL.
    $usuario = Usuario::factory()->create([
        'nombre' => 'Camila',
        'apellido_paterno' => null,
        'apellido_materno' => null,
    ]);

    $this->actingAs($usuario)
        ->get('/profile')
        ->assertOk()
        ->assertSee('Camila')
        ->assertSee('—');
});

test('quien entra con contraseña ve la opción de cambiarla', function () {
    $this->actingAs(Usuario::factory()->create())
        ->get('/profile')
        ->assertOk()
        ->assertSeeVolt('profile.update-password-form');
});

test('quien entra con Microsoft no ve la opción de cambiar la contraseña', function () {
    $usuario = Usuario::factory()->create([
        'password' => null,
        'microsoft_id' => '00000000-0000-0000-0000-000000000001',
    ]);

    expect($usuario->tieneContrasenaLocal())->toBeFalse();

    $this->actingAs($usuario)
        ->get('/profile')
        ->assertOk()
        ->assertDontSeeVolt('profile.update-password-form')
        ->assertDontSee('Cambiar contraseña');
});

test('el perfil no ofrece eliminar la cuenta', function () {
    // Los usuarios no se borran, se desactivan (usuarios.activo).
    $this->actingAs(Usuario::factory()->create())
        ->get('/profile')
        ->assertOk()
        ->assertDontSeeVolt('profile.delete-user-form')
        ->assertDontSee('Eliminar cuenta');
});
