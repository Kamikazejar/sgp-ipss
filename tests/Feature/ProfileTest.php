<?php

use App\Models\BitacoraAuditoria;
use App\Models\Comuna;
use App\Models\Usuario;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Volt\Volt;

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
})->with(['estudiante', 'coordinador', 'director', 'administrador']);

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

test('el estudiante ve su ficha con un aviso sobre la carrera', function () {
    $estudiante = crearEstudiante();

    $this->actingAs($estudiante->usuario)
        ->get('/profile')
        ->assertOk()
        ->assertSee('Datos de estudiante')
        ->assertSee('Tu carrera: '.$estudiante->carrera->nombre)
        ->assertSee('si no es la tuya, ellos no verán')
        ->assertSee($estudiante->rut)
        ->assertSee($estudiante->telefono);
});

test('los funcionarios no ven datos de estudiante en su perfil', function () {
    $this->actingAs(usuarioConRol('director'))
        ->get('/profile')
        ->assertOk()
        ->assertDontSee('Datos de estudiante')
        ->assertDontSee('Tu carrera:');
});

test('el estudiante corrige su teléfono y su domicilio en Mi perfil', function () {
    $estudiante = crearEstudiante();
    $rut = $estudiante->rut;
    $carrera = $estudiante->carrera_id;
    $antes = $estudiante->direccion.', '.$estudiante->comuna->nombre;
    $comuna = Comuna::factory()->create(['nombre' => 'Providencia']);

    $this->actingAs($estudiante->usuario)
        ->get('/profile')
        ->assertSeeVolt('profile.datos-de-contacto')
        ->assertSee('Tus datos de contacto')
        ->assertSee('value="'.$estudiante->telefono.'"', false)
        ->assertSee('Tu carrera, tu RUT y tu año de ingreso los corrige coordinación');

    Volt::actingAs($estudiante->usuario)
        ->test('profile.datos-de-contacto')
        ->assertSet('telefono', $estudiante->telefono)
        ->set('telefono', '+56 9 7777 8888')
        ->set('direccion', 'Los Leones 456')
        ->set('comuna_id', (string) $comuna->id)
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertDispatched('datos-de-contacto-guardados');

    expect($estudiante->fresh())
        ->telefono->toBe('+56 9 7777 8888')
        ->direccion->toBe('Los Leones 456')
        ->comuna_id->toBe($comuna->id)
        // Lo demás no se toca.
        ->rut->toBe($rut)
        ->carrera_id->toBe($carrera);

    $registro = BitacoraAuditoria::where('accion', 'editar_estudiante')->sole();

    expect($registro->usuario_id)->toBe($estudiante->usuario_id)
        ->and($registro->detalle)->toBe([
            'correo' => $estudiante->usuario->email,
            'telefono' => ['antes' => $estudiante->telefono, 'despues' => '+56 9 7777 8888'],
            'domicilio' => ['antes' => $antes, 'despues' => 'Los Leones 456, Providencia'],
        ]);
});

test('Mi perfil valida el teléfono, el domicilio y la comuna', function () {
    $estudiante = crearEstudiante();

    Volt::actingAs($estudiante->usuario)
        ->test('profile.datos-de-contacto')
        ->set('telefono', 'abc')
        ->set('direccion', '')
        ->set('comuna_id', '999999')
        ->call('guardar')
        ->assertHasErrors(['telefono' => 'regex', 'direccion' => 'required', 'comuna_id' => 'exists'])
        ->assertNotDispatched('datos-de-contacto-guardados');

    expect(BitacoraAuditoria::count())->toBe(0);
});

test('quien no es estudiante no tiene datos de contacto que corregir', function () {
    $this->actingAs(usuarioConRol('director'))
        ->get('/profile')
        ->assertDontSeeVolt('profile.datos-de-contacto');

    Volt::actingAs(usuarioConRol('director'))
        ->test('profile.datos-de-contacto')
        ->assertForbidden();
});
