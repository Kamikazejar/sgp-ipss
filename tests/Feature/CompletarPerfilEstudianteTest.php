<?php

use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estudiante;
use App\Models\Rol;
use App\Models\Usuario;
use App\Rules\RutChileno;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\RoleSeeder;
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
