<?php

use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\ContrasenaConsola;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\DemoUserSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

test('crea una cuenta de administrador con contraseña en la demo', function () {
    $this->artisan('sgp:admin', ['email' => '  Soporte@IPSS.cl '])
        ->expectsQuestion('Nombres', 'Ana')
        ->expectsQuestion('Apellido paterno', 'Pérez')
        ->expectsQuestion('Apellido materno (deja vacío si no tiene)', '')
        ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura')
        ->expectsQuestion('Repite la contraseña', 'clave-segura')
        ->expectsOutputToContain('soporte@ipss.cl: cuenta creada, rol administrador asignado.')
        ->assertSuccessful();

    $usuario = Usuario::where('email', 'soporte@ipss.cl')->firstOrFail();

    expect($usuario->esAdministrador())->toBeTrue()
        ->and($usuario->nombre)->toBe('Ana')
        ->and($usuario->apellido_materno)->toBeNull()
        ->and(Auth::validate(['email' => 'soporte@ipss.cl', 'password' => 'clave-segura']))->toBeTrue();

    $registro = BitacoraAuditoria::where('accion', 'asignar_administrador')->sole();

    expect($registro->registro_id)->toBe($usuario->id)
        ->and($registro->usuario_id)->toBeNull()
        ->and($registro->detalle['origen'])->toBe('consola (sgp:admin)');
});

test('en la versión oficial crea la cuenta sin contraseña', function () {
    config(['sgp.ingreso_local' => false]);

    $this->artisan('sgp:admin', ['email' => 'soporte@ipss.cl'])
        ->expectsQuestion('Nombres', 'Ana')
        ->expectsQuestion('Apellido paterno', 'Pérez')
        ->expectsQuestion('Apellido materno (deja vacío si no tiene)', 'Soto')
        ->expectsOutputToContain('ingresar con su cuenta de Microsoft')
        ->assertSuccessful();

    $usuario = Usuario::where('email', 'soporte@ipss.cl')->firstOrFail();

    // Se vincula con Microsoft por el correo en su primer ingreso (README, sección 18).
    expect($usuario->password)->toBeNull()
        ->and($usuario->microsoft_id)->toBeNull()
        ->and($usuario->esAdministrador())->toBeTrue();
});

test('a una cuenta que existe la reactiva y le da el rol, sin pedir datos', function () {
    $usuario = usuarioConRol(Rol::DIRECTOR);
    $usuario->update(['activo' => false]);

    $this->artisan('sgp:admin', ['email' => $usuario->email])
        ->expectsOutputToContain('cuenta reactivada, rol administrador asignado.')
        ->assertSuccessful();

    $usuario = $usuario->fresh();

    expect($usuario->activo)->toBeTrue()
        ->and($usuario->esAdministrador())->toBeTrue()
        ->and($usuario->tieneRol(Rol::DIRECTOR))->toBeTrue()
        ->and(Hash::check('password', $usuario->password))->toBeTrue();
});

test('con --contrasena cambia la contraseña de una cuenta que existe', function () {
    $usuario = usuarioConRol(Rol::ADMINISTRADOR);

    $this->artisan('sgp:admin', ['email' => $usuario->email, '--contrasena' => true])
        ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'otra-clave')
        ->expectsQuestion('Repite la contraseña', 'otra-clave')
        ->expectsOutputToContain('contraseña cambiada')
        ->assertSuccessful();

    expect(Hash::check('otra-clave', $usuario->fresh()->password))->toBeTrue();
});

test('si ya era administrador no cambia nada', function () {
    $usuario = usuarioConRol(Rol::ADMINISTRADOR);

    $this->artisan('sgp:admin', ['email' => $usuario->email])
        ->expectsOutputToContain('ya era administrador')
        ->assertSuccessful();

    expect(BitacoraAuditoria::count())->toBe(0);
});

test('rechaza las cuentas de estudiante', function () {
    $estudiante = usuarioConRol(Rol::ESTUDIANTE);

    $this->artisan('sgp:admin', ['email' => $estudiante->email])
        ->expectsOutputToContain('cuenta de funcionario')
        ->assertFailed();

    $this->artisan('sgp:admin', ['email' => 'alguien@estudiante.ipss.cl'])
        ->expectsOutputToContain('cuenta de funcionario')
        ->assertFailed();

    expect($estudiante->fresh()->esAdministrador())->toBeFalse()
        ->and(Usuario::where('email', 'alguien@estudiante.ipss.cl')->exists())->toBeFalse();
});

test('rechaza un correo inválido o una contraseña que no sirve', function () {
    $this->artisan('sgp:admin', ['email' => 'no-es-correo'])
        ->expectsOutputToContain('no es válido')
        ->assertFailed();

    $this->artisan('sgp:admin', ['email' => 'soporte@ipss.cl'])
        ->expectsQuestion('Nombres', 'Ana')
        ->expectsQuestion('Apellido paterno', 'Pérez')
        ->expectsQuestion('Apellido materno (deja vacío si no tiene)', '')
        ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'corta')
        ->expectsQuestion('Repite la contraseña', 'corta')
        ->expectsOutputToContain('al menos 8 caracteres')
        ->assertFailed();

    $this->artisan('sgp:admin', ['email' => 'soporte@ipss.cl'])
        ->expectsQuestion('Nombres', 'Ana')
        ->expectsQuestion('Apellido paterno', 'Pérez')
        ->expectsQuestion('Apellido materno (deja vacío si no tiene)', '')
        ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'clave-segura')
        ->expectsQuestion('Repite la contraseña', 'otra-cosa')
        ->expectsOutputToContain('no coinciden')
        ->assertFailed();

    expect(Usuario::where('email', 'soporte@ipss.cl')->exists())->toBeFalse();
});

/** Ejecuta DemoUserSeeder respondiendo la contraseña y su confirmación. */
function sembrarCuentasDemo(string $contrasena, ?string $confirmacion = null)
{
    test()->seed(CarreraSeeder::class);
    app()->detectEnvironment(fn () => 'local');

    return test()->artisan('db:seed', ['--class' => DemoUserSeeder::class])
        ->expectsQuestion('Ingresa una contraseña para las cuentas de demostración (mínimo 8 caracteres)', $contrasena)
        ->expectsQuestion('Repite la contraseña', $confirmacion ?? $contrasena);
}

test('la demo crea las cuentas de coordinación, dirección y administración', function () {
    sembrarCuentasDemo('clave-demo')
        ->expectsOutputToContain('administracion.prueba@ipss.cl')
        ->assertSuccessful();

    $informatica = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();

    foreach ([
        'coordinacion.prueba@ipss.cl' => Rol::COORDINADOR,
        'direccion.prueba@ipss.cl' => Rol::DIRECTOR,
        'administracion.prueba@ipss.cl' => Rol::ADMINISTRADOR,
    ] as $email => $rol) {
        $usuario = Usuario::where('email', $email)->firstOrFail();

        expect($usuario->tieneRol($rol))->toBeTrue()
            ->and(Auth::validate(['email' => $email, 'password' => 'clave-demo']))->toBeTrue();

        // El administrador no tiene carreras a cargo: como soporte, ve todas.
        expect($usuario->carrerasACargo->pluck('id')->all())
            ->toBe($rol === Rol::ADMINISTRADOR ? [] : [$informatica->id]);
    }
});

test('volver a ejecutar la demo cambia la contraseña de las cuentas que ya existen', function () {
    sembrarCuentasDemo('primera-clave')->assertSuccessful();

    Usuario::where('email', 'direccion.prueba@ipss.cl')->update(['activo' => false]);

    sembrarCuentasDemo('segunda-clave')->assertSuccessful();

    expect(Usuario::where('email', 'like', '%.prueba@ipss.cl')->count())->toBe(3)
        ->and(Auth::validate(['email' => 'direccion.prueba@ipss.cl', 'password' => 'primera-clave']))->toBeFalse()
        ->and(Auth::validate(['email' => 'direccion.prueba@ipss.cl', 'password' => 'segunda-clave']))->toBeTrue()
        ->and(Usuario::where('email', 'direccion.prueba@ipss.cl')->value('activo'))->toBeTrue();
});

test('la demo no crea cuentas si las contraseñas no coinciden o son cortas', function () {
    sembrarCuentasDemo('clave-demo', 'otra-clave')->expectsOutputToContain('no coinciden');
    sembrarCuentasDemo('corta')->expectsOutputToContain('al menos 8 caracteres');

    expect(Usuario::count())->toBe(0);
});

test('una ñ o una tilde escrita en la consola de Windows sirve después en el navegador', function () {
    // hiddeninput.exe entrega "contraseña" en la página de códigos 850: la ñ es el byte A4.
    expect(ContrasenaConsola::aUtf8("contrase\xA4a"))->toBe('contraseña')
        ->and(ContrasenaConsola::aUtf8('contraseña'))->toBe('contraseña')
        ->and(ContrasenaConsola::aUtf8('clave-simple'))->toBe('clave-simple');
})->skip(! function_exists('sapi_windows_cp_conv'), 'Solo en Windows');
