<?php

namespace Tests\Feature\Auth;

use App\Models\Usuario;
use Database\Seeders\RoleSeeder;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

/** Formulario de registro con datos válidos; cada prueba cambia lo que necesita. */
function registro(array $datos = [])
{
    $component = Volt::test('pages.auth.register');

    foreach ([
        'nombre' => 'Camila Andrea',
        'apellido_paterno' => 'Rojas',
        'apellido_materno' => 'Soto',
        'email' => 'prueba@estudiante.ipss.cl',
        'password' => 'password',
        'password_confirmation' => 'password',
        ...$datos,
    ] as $campo => $valor) {
        $component->set($campo, $valor);
    }

    return $component->call('register');
}

test('registration screen can be rendered', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSeeVolt('pages.auth.register')
        ->assertSee('Nombres')
        ->assertSee('Apellido paterno')
        ->assertSee('Apellido materno')
        ->assertSee('Crear cuenta');
});

test('students can register with institutional email', function () {
    registro()
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = Usuario::where('email', 'prueba@estudiante.ipss.cl')->firstOrFail();

    expect($user->nombre)->toBe('Camila Andrea')
        ->and($user->apellido_paterno)->toBe('Rojas')
        ->and($user->apellido_materno)->toBe('Soto')
        ->and($user->nombre_completo)->toBe('Camila Andrea Rojas Soto')
        ->and($user->roles()->pluck('roles.nombre')->all())->toBe(['estudiante']);
});

test('names are trimmed and the email is saved in lowercase', function () {
    registro([
        'nombre' => '  Camila  ',
        'apellido_paterno' => ' Rojas ',
        'email' => '  Prueba@Estudiante.IPSS.cl ',
    ])->assertHasNoErrors();

    $user = Usuario::firstOrFail();

    expect($user->nombre)->toBe('Camila')
        ->and($user->apellido_paterno)->toBe('Rojas')
        ->and($user->email)->toBe('prueba@estudiante.ipss.cl');
});

test('the maternal surname is optional', function () {
    registro(['apellido_materno' => '  '])->assertHasNoErrors();

    expect(Usuario::firstOrFail()->apellido_materno)->toBeNull();
});

test('names and paternal surname are required', function (string $campo, string $mensaje) {
    $component = registro([$campo => ''])
        ->assertHasErrors([$campo => 'required']);

    expect($component->errors()->first($campo))->toBe($mensaje);

    $this->assertGuest();
    $this->assertDatabaseCount('usuarios', 0);
})->with([
    ['nombre', 'Debes completar el campo nombres.'],
    ['apellido_paterno', 'Debes completar el campo apellido paterno.'],
]);

test('an email can only be registered once', function () {
    Usuario::factory()->create(['email' => 'prueba@estudiante.ipss.cl']);

    $component = registro()->assertHasErrors(['email' => 'unique']);

    expect($component->errors()->first('email'))->toBe('Ya existe una cuenta con este correo.');
});

test('registration rejects unauthorized email domains', function (string $email) {
    registro(['email' => $email])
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
