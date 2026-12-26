<?php

use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estudiante;
use App\Models\Rol;
use App\Models\Usuario;
use App\Rules\RutChileno;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed([RoleSeeder::class, CarreraSeeder::class]);

    $this->usuario = Usuario::factory()->create();
    $this->usuario->roles()->attach(Rol::where('nombre', 'estudiante')->firstOrFail()->id);

    $this->carrera = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
    $this->comuna = Comuna::factory()->create(['nombre' => 'Santiago']);
});

function formularioPerfilValido(): Testable
{
    return Volt::test('pages.estudiante.completar-perfil')
        ->set('rut', '12.345.678-5')
        ->set('carrera_id', (string) test()->carrera->id)
        ->set('telefono', '+56 9 1234 5678')
        ->set('direccion', 'Calle Prueba 123')
        ->set('comuna_id', (string) test()->comuna->id)
        ->set('anio_ingreso', '2023')
        ->set('trabaja_en_area', true);
}

test('a student without profile is sent to complete it', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.dashboard'))
        ->assertRedirect(route('student.complete-profile'));
});

test('the complete profile screen lists the active careers', function () {
    Carrera::factory()->inactiva()->create(['nombre' => 'Carrera Cerrada']);

    $this->actingAs($this->usuario)
        ->get(route('student.complete-profile'))
        ->assertOk()
        ->assertSeeVolt('pages.estudiante.completar-perfil')
        ->assertSee('Ingeniería en Informática')
        ->assertDontSee('Carrera Cerrada');
});

test('a student can complete the profile and then use the panel', function () {
    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->call('guardar')
        ->call('confirmarCarrera')
        ->assertHasNoErrors()
        ->assertRedirect(route('student.dashboard', absolute: false));

    $this->assertDatabaseHas('estudiantes', [
        'usuario_id' => $this->usuario->id,
        'carrera_id' => $this->carrera->id,
        'rut' => '12345678-5',
        'telefono' => '+56 9 1234 5678',
        'direccion' => 'Calle Prueba 123',
        'comuna_id' => $this->comuna->id,
        'anio_ingreso' => 2023,
        'trabaja_en_area' => true,
    ]);

    $this->get(route('student.dashboard'))->assertOk();
});

test('the form warns that the career decides who reviews the requests', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.complete-profile'))
        ->assertSee('Elige con cuidado: es un dato muy importante.')
        ->assertSee('Si eliges una que no es la tuya, ellos no verán tus solicitudes.');
});

test('with valid data, the career is confirmed before saving', function () {
    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertDispatched('open-modal', 'confirmar-carrera')
        ->assertSee('¿Esta es tu carrera?')
        ->assertSee('Ingeniería en Informática')
        ->assertNoRedirect();

    $this->assertDatabaseCount('estudiantes', 0);
});

test('with errors, the confirmation is not shown', function () {
    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->set('rut', '12.345.678-9')
        ->call('guardar')
        ->assertHasErrors(['rut'])
        ->assertNotDispatched('open-modal');
});

test('a confirmed career is not asked again, unless it changes', function () {
    $otra = Carrera::where('nombre', '!=', 'Ingeniería en Informática')->where('activa', true)->firstOrFail();

    $this->actingAs($this->usuario);

    // Confirmó la carrera, pero el RUT tenía un error.
    $formulario = formularioPerfilValido()
        ->set('rut', '12.345.678-9')
        ->call('confirmarCarrera')
        ->assertHasErrors(['rut'])
        ->set('rut', '12.345.678-5');

    // Si cambia la carrera, se pregunta de nuevo y no se guarda.
    $formulario->set('carrera_id', (string) $otra->id)
        ->call('guardar')
        ->assertDispatched('open-modal', 'confirmar-carrera')
        ->assertSee($otra->nombre);

    $this->assertDatabaseCount('estudiantes', 0);

    // Confirmada la nueva, se guarda.
    $formulario->call('confirmarCarrera')->assertRedirect(route('student.dashboard', absolute: false));

    expect(Estudiante::sole()->carrera_id)->toBe($otra->id);
});

test('the same confirmed career does not ask again after fixing another field', function () {
    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->set('rut', '12.345.678-9')
        ->call('confirmarCarrera')
        ->assertHasErrors(['rut'])
        ->set('rut', '12.345.678-5')
        ->call('guardar')
        ->assertNotDispatched('open-modal')
        ->assertRedirect(route('student.dashboard', absolute: false));

    $this->assertDatabaseCount('estudiantes', 1);
});

test('the browser cannot mark the career as confirmed', function () {
    $this->actingAs($this->usuario);

    formularioPerfilValido()->set('carreraConfirmada', true);
})->throws(CannotUpdateLockedPropertyException::class);

test('a rut with a wrong check digit is rejected', function () {
    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->set('rut', '12.345.678-9')
        ->call('guardar')
        ->assertHasErrors(['rut']);

    $this->assertDatabaseCount('estudiantes', 0);
});

test('a rut already used by another student is rejected', function () {
    Estudiante::factory()->create(['rut' => '12345678-5']);

    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->call('guardar')
        ->assertHasErrors(['rut' => 'unique']);
});

test('an inactive career cannot be chosen', function () {
    $cerrada = Carrera::factory()->inactiva()->create();

    $this->actingAs($this->usuario);

    formularioPerfilValido()
        ->set('carrera_id', (string) $cerrada->id)
        ->call('guardar')
        ->assertHasErrors(['carrera_id' => 'exists']);
});

test('a student with a complete profile is sent back to the panel', function () {
    Estudiante::factory()->create(['usuario_id' => $this->usuario->id]);

    $this->actingAs($this->usuario)
        ->get(route('student.complete-profile'))
        ->assertRedirect(route('student.dashboard'));
});

test('staff cannot open the student profile form', function () {
    $director = Usuario::factory()->create();
    $director->roles()->attach(Rol::where('nombre', 'director')->firstOrFail()->id);

    $this->actingAs($director)
        ->get(route('student.complete-profile'))
        ->assertForbidden();
});

test('the rut is normalized and validated with modulo 11', function (string $escrito, string $normalizado, bool $valido) {
    expect(RutChileno::normalizar($escrito))->toBe($normalizado);

    $errores = validator(['rut' => $normalizado], ['rut' => [new RutChileno]])->errors();

    expect($errores->isEmpty())->toBe($valido);
})->with([
    ['12.345.678-5', '12345678-5', true],
    ['11111111-1', '11111111-1', true],
    ['5.126.663-3', '5126663-3', true],
    ['6.000.000-k', '6000000-K', true],
    ['20.123.456-k', '20123456-K', false],
    ['12.345.678-9', '12345678-9', false],
]);
