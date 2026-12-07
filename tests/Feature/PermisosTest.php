<?php

use App\Models\Permiso;
use App\Models\Rol;
use Database\Seeders\PermisoSeeder;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
});

function rol(string $nombre): Rol
{
    return Rol::where('nombre', $nombre)->firstOrFail();
}

function permiso(string $nombre): Permiso
{
    return Permiso::where('nombre', $nombre)->firstOrFail();
}

test('el seeder crea el catálogo y marca las casillas por defecto', function () {
    expect(Permiso::pluck('nombre')->all())->toEqualCanonicalizing(array_keys(Permiso::CATALOGO));

    // Demo: director y coordinador con los mismos permisos.
    foreach ([Permiso::SOLICITUDES_VER, Permiso::SOLICITUDES_REVISAR, Permiso::SOLICITUDES_RESOLVER] as $nombre) {
        expect(permiso($nombre)->roles->pluck('nombre')->all())
            ->toEqualCanonicalizing([Rol::DIRECTOR, Rol::COORDINADOR]);
    }
});

test('cada rol tiene los permisos de sus casillas', function () {
    expect(usuarioConRol(Rol::DIRECTOR)->tienePermiso(Permiso::SOLICITUDES_VER))->toBeTrue()
        ->and(usuarioConRol(Rol::COORDINADOR)->tienePermiso(Permiso::SOLICITUDES_VER))->toBeTrue()
        ->and(usuarioConRol(Rol::ESTUDIANTE)->tienePermiso(Permiso::SOLICITUDES_VER))->toBeFalse();
});

test('el administrador tiene todos los permisos aunque no tenga casillas marcadas', function () {
    $administrador = usuarioConRol(Rol::ADMINISTRADOR);

    expect(rol(Rol::ADMINISTRADOR)->permisos)->toBeEmpty();

    foreach (array_keys(Permiso::CATALOGO) as $nombre) {
        expect($administrador->tienePermiso($nombre))->toBeTrue();
    }
});

test('desmarcar las casillas de un rol le quita el acceso', function () {
    rol(Rol::DIRECTOR)->permisos()->detach();

    $director = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');

    $this->actingAs($director)->get(route('staff.practices.index'))->assertForbidden();

    // Sigue entrando a su panel, pero sin tarjetas ni menú de solicitudes.
    $this->actingAs($director)
        ->get(route('staff.dashboard'))
        ->assertOk()
        ->assertSee('Sin funciones asignadas')
        ->assertDontSee(route('staff.practices.index'));

    // Al coordinador no le afecta: la casilla es por rol.
    $this->actingAs(coordinadorDe('Ingeniería en Informática'))
        ->get(route('staff.practices.index'))
        ->assertOk();
});

test('marcar la casilla a un rol nuevo le da el acceso, sin tocar el código', function () {
    $rol = Rol::create(['nombre' => 'secretaria', 'descripcion' => 'Secretaría académica']);

    $usuario = funcionarioDe('secretaria', 'Ingeniería en Informática');

    $this->actingAs($usuario)->get(route('staff.practices.index'))->assertForbidden();

    $rol->permisos()->attach(permiso(Permiso::SOLICITUDES_VER)->id);

    $this->actingAs($usuario->fresh())
        ->get(route('staff.practices.index'))
        ->assertOk();
});

test('volver a correr el seeder no marca de nuevo lo que alguien desmarcó', function () {
    rol(Rol::DIRECTOR)->permisos()->detach(permiso(Permiso::SOLICITUDES_VER)->id);

    $this->seed(PermisoSeeder::class);

    expect(permiso(Permiso::SOLICITUDES_VER)->roles->pluck('nombre')->all())->toBe([Rol::COORDINADOR])
        ->and(Permiso::count())->toBe(count(Permiso::CATALOGO));
});

test('el menú muestra el enlace a solicitudes y todos los roles de la persona', function () {
    $usuario = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
    $usuario->roles()->attach(rol(Rol::ADMINISTRADOR)->id);

    $this->actingAs($usuario->fresh())
        ->get(route('staff.dashboard'))
        ->assertOk()
        ->assertSee(route('staff.practices.index'))
        ->assertSee('Dirección de carrera · Administración del sistema');
});

test('el estudiante no ve el enlace a solicitudes', function () {
    $this->actingAs(crearEstudiante()->usuario)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertDontSee(route('staff.practices.index'));
});
