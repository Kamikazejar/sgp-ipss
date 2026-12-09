<?php

use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/*
| Pantalla "Roles y permisos": solo el administrador. Las casillas se marcan al rol y
| rigen para todas las personas con ese rol apenas se guardan.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Notification::fake();

    $this->admin = usuarioConRol(Rol::ADMINISTRADOR);
});

function rolDelSistema(string $nombre): Rol
{
    return Rol::where('nombre', $nombre)->firstOrFail();
}

/** Lo que el rol tiene marcado ahora en la BD. */
function casillasDe(string $nombre): array
{
    return rolDelSistema($nombre)->permisos()->orderBy('nombre')->pluck('nombre')->all();
}

/**
 * Envía la tabla como lo hace la pantalla: la lista de roles que mostraba y, por rol,
 * las casillas marcadas.
 *
 * @param  array<string, list<string>>  $casillas  nombre del rol => permisos marcados
 */
function guardarCasillas(Usuario $admin, array $casillas, ?array $roles = null): TestResponse
{
    $roles ??= array_keys($casillas);
    $permisos = [];

    foreach ($casillas as $nombre => $marcados) {
        $permisos[rolDelSistema($nombre)->id] = $marcados;
    }

    return test()->actingAs($admin)
        ->from(route('admin.roles.index'))
        ->put(route('admin.roles.permissions'), [
            'roles' => array_map(fn (string $nombre) => rolDelSistema($nombre)->id, $roles),
            'permisos' => $permisos,
        ]);
}

/** Si la casilla del rol y permiso aparece marcada en la página. */
function casillaMarcada(string $html, Rol $rol, string $permiso): bool
{
    $patron = '/name="permisos\['.$rol->id.'\]\[\]"\s+value="'.preg_quote($permiso, '/').'"\s+data-rol="'.$rol->id.'"\s+(checked)?/';

    expect(preg_match($patron, $html, $coincidencia))->toBe(1, "No está la casilla {$rol->nombre} / {$permiso}");

    return ($coincidencia[1] ?? '') === 'checked';
}

/** Las tres casillas de solicitudes, en el orden de casillasDe(). */
function todas(): array
{
    return [Permiso::SOLICITUDES_RESOLVER, Permiso::SOLICITUDES_REVISAR, Permiso::SOLICITUDES_VER];
}

/** Las de Coordinación de inicio: las de solicitudes, corregir estudiantes, periodos y plantillas. */
function delCoordinador(): array
{
    return [Permiso::EQUIPOS_GESTIONAR, Permiso::ESTUDIANTES_EDITAR, Permiso::PERIODOS_GESTIONAR, Permiso::PLANTILLAS_GESTIONAR, ...todas()];
}

/** Las de Dirección de inicio: las de Coordinación y registrar funcionarios. */
function delDirector(): array
{
    return [Permiso::EQUIPOS_GESTIONAR, Permiso::ESTUDIANTES_EDITAR, Permiso::FUNCIONARIOS_GESTIONAR, Permiso::PERIODOS_GESTIONAR, Permiso::PLANTILLAS_GESTIONAR, ...todas()];
}

test('solo el administrador entra a roles y permisos', function () {
    foreach ([Rol::DIRECTOR, Rol::COORDINADOR, Rol::ESTUDIANTE] as $nombre) {
        $this->actingAs(usuarioConRol($nombre))->get(route('admin.roles.index'))->assertForbidden();
    }

    $director = usuarioConRol(Rol::DIRECTOR);
    $this->actingAs($director)->put(route('admin.roles.permissions'), ['roles' => [rolDelSistema(Rol::DIRECTOR)->id]])->assertForbidden();
    $this->actingAs($director)->post(route('admin.roles.store'), ['nombre' => 'Tutoría'])->assertForbidden();

    expect(casillasDe(Rol::DIRECTOR))->toBe(delDirector())
        ->and(Rol::where('descripcion', 'Tutoría')->exists())->toBeFalse();

    // El enlace del menú y la tarjeta del panel, solo para el administrador.
    $this->actingAs($director)->get(route('staff.dashboard'))->assertDontSee(route('admin.roles.index'));
    $this->actingAs($this->admin)->get(route('staff.dashboard'))
        ->assertSee(route('admin.roles.index'))
        ->assertSee('› Roles y permisos', false);

});

test('sin sesión, lleva al inicio de sesión', function () {
    $this->get(route('admin.roles.index'))->assertRedirect(route('login'));
});

test('la tabla muestra las casillas de cada rol, con el administrador fijo y sin el estudiante', function () {
    rolDelSistema(Rol::COORDINADOR)->permisos()->detach(Permiso::where('nombre', Permiso::SOLICITUDES_RESOLVER)->value('id'));

    $html = $this->actingAs($this->admin)
        ->get(route('admin.roles.index'))
        ->assertOk()
        ->assertSeeInOrder(['Coordinación académica', 'Dirección de carrera', 'Administración del sistema'])
        ->assertSeeInOrder(array_values(Permiso::CATALOGO))
        ->assertSee('Administración tiene todos los permisos, fijos: nunca pierde el acceso.')
        ->assertDontSee('permisos['.rolDelSistema(Rol::ESTUDIANTE)->id.']', false)
        ->assertDontSee('permisos['.rolDelSistema(Rol::ADMINISTRADOR)->id.']', false)
        ->getContent();

    expect(casillaMarcada($html, rolDelSistema(Rol::COORDINADOR), Permiso::SOLICITUDES_VER))->toBeTrue()
        ->and(casillaMarcada($html, rolDelSistema(Rol::COORDINADOR), Permiso::SOLICITUDES_RESOLVER))->toBeFalse()
        ->and(casillaMarcada($html, rolDelSistema(Rol::DIRECTOR), Permiso::SOLICITUDES_RESOLVER))->toBeTrue()
        // Las del administrador están marcadas y no se pueden cambiar.
        ->and(substr_count($html, 'checked disabled'))->toBe(count(Permiso::CATALOGO));
});

test('quitar una casilla le quita el permiso a todas las personas con ese rol', function () {
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $director = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    guardarCasillas($this->admin, [
        Rol::COORDINADOR => [Permiso::EQUIPOS_GESTIONAR, Permiso::ESTUDIANTES_EDITAR, Permiso::PERIODOS_GESTIONAR, Permiso::PLANTILLAS_GESTIONAR, Permiso::SOLICITUDES_VER, Permiso::SOLICITUDES_REVISAR],
        Rol::DIRECTOR => delDirector(),
    ])
        ->assertRedirect(route('admin.roles.index'))
        ->assertSessionHas('roles_resultado', [
            'titulo' => 'Cambios guardados. Ya rigen para todas las personas con esos roles.',
            'detalle' => ['Coordinación académica: se quitó «Aprobar o rechazar solicitudes».'],
        ]);

    expect(casillasDe(Rol::COORDINADOR))->toBe([Permiso::EQUIPOS_GESTIONAR, Permiso::ESTUDIANTES_EDITAR, Permiso::PERIODOS_GESTIONAR, Permiso::PLANTILLAS_GESTIONAR, Permiso::SOLICITUDES_REVISAR, Permiso::SOLICITUDES_VER])
        ->and(casillasDe(Rol::DIRECTOR))->toBe(delDirector())
        ->and(BitacoraAuditoria::where('accion', 'cambiar_permisos_rol')->sole())
        ->usuario_id->toBe($this->admin->id)
        ->detalle->toBe([
            'rol' => Rol::COORDINADOR,
            'antes' => delCoordinador(),
            'despues' => [Permiso::EQUIPOS_GESTIONAR, Permiso::ESTUDIANTES_EDITAR, Permiso::PERIODOS_GESTIONAR, Permiso::PLANTILLAS_GESTIONAR, Permiso::SOLICITUDES_REVISAR, Permiso::SOLICITUDES_VER],
        ]);

    // Rige de inmediato: la coordinadora ya no puede aprobar; el director sí.
    $this->actingAs($coordinador)->post(route('staff.practices.approve', $solicitud))->assertForbidden();
    $this->actingAs($coordinador)->get(route('staff.practices.show', $solicitud))->assertDontSee('Aprobar');
    $this->actingAs($director)->post(route('staff.practices.approve', $solicitud))->assertSessionHasNoErrors();

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA);

    // Marcarla de nuevo devuelve el permiso.
    guardarCasillas($this->admin, [Rol::COORDINADOR => delCoordinador()])
        ->assertSessionHas('roles_resultado.detalle', ['Coordinación académica: se agregó «Aprobar o rechazar solicitudes».']);

    expect(casillasDe(Rol::COORDINADOR))->toBe(delCoordinador());
});

test('una casilla que necesita «ver» no se guarda sin ella', function () {
    guardarCasillas($this->admin, [
        Rol::COORDINADOR => [Permiso::SOLICITUDES_RESOLVER],
        Rol::DIRECTOR => [],
    ])->assertSessionHasErrors(['permisos' => '«Coordinación académica»: «Aprobar o rechazar solicitudes» necesita también '
        .'«Ver las solicitudes de las carreras a cargo, con sus documentos e historial».']);

    // No se guarda nada, tampoco lo del otro rol.
    expect(casillasDe(Rol::COORDINADOR))->toBe(delCoordinador())
        ->and(casillasDe(Rol::DIRECTOR))->toBe(delDirector());

    // El error se ve bajo la tabla, con las casillas como el administrador las dejó.
    $html = $this->actingAs($this->admin)
        ->followingRedirects()
        ->from(route('admin.roles.index'))
        ->put(route('admin.roles.permissions'), [
            'roles' => [rolDelSistema(Rol::COORDINADOR)->id],
            'permisos' => [rolDelSistema(Rol::COORDINADOR)->id => [Permiso::SOLICITUDES_REVISAR]],
        ])
        ->assertSee('«Tomar solicitudes en revisión y pedir correcciones al estudiante» necesita también', false)
        ->getContent();

    expect(casillaMarcada($html, rolDelSistema(Rol::COORDINADOR), Permiso::SOLICITUDES_REVISAR))->toBeTrue()
        ->and(casillaMarcada($html, rolDelSistema(Rol::COORDINADOR), Permiso::SOLICITUDES_VER))->toBeFalse();
});

test('sin cambios, avisa que no había nada que guardar', function () {
    guardarCasillas($this->admin, [Rol::COORDINADOR => delCoordinador(), Rol::DIRECTOR => delDirector()])
        ->assertSessionHas('roles_resultado', ['titulo' => 'No había cambios que guardar.', 'detalle' => []]);

    expect(BitacoraAuditoria::where('accion', 'cambiar_permisos_rol')->count())->toBe(0);
});

test('solo se tocan los roles editables que estaban en la pantalla', function () {
    $tutoria = Rol::create(['nombre' => 'tutoria', 'descripcion' => 'Tutoría']);
    $tutoria->permisos()->attach(Permiso::where('nombre', Permiso::SOLICITUDES_VER)->value('id'));

    // Tutoría se creó después de abrir la pantalla: no venía en la lista y no se toca.
    guardarCasillas($this->admin, [Rol::COORDINADOR => [Permiso::SOLICITUDES_VER]], roles: [Rol::COORDINADOR])
        ->assertSessionHasNoErrors();

    expect(casillasDe('tutoria'))->toBe([Permiso::SOLICITUDES_VER]);

    // Estudiante y administrador no tienen casillas, aunque alguien las envíe.
    guardarCasillas($this->admin, [
        Rol::ESTUDIANTE => [Permiso::SOLICITUDES_VER],
        Rol::ADMINISTRADOR => [],
    ])->assertSessionHas('roles_resultado.titulo', 'No había cambios que guardar.');

    expect(casillasDe(Rol::ESTUDIANTE))->toBe([])
        ->and($this->admin->fresh()->tienePermiso(Permiso::SOLICITUDES_RESOLVER))->toBeTrue();
});

test('una casilla que no existe se rechaza', function () {
    guardarCasillas($this->admin, [Rol::COORDINADOR => [Permiso::SOLICITUDES_VER, 'todo.el.poder']])
        ->assertSessionHasErrors(['permisos.'.rolDelSistema(Rol::COORDINADOR)->id.'.1' => 'Las casillas enviadas no son válidas. Recarga la página e inténtalo de nuevo.']);

    expect(casillasDe(Rol::COORDINADOR))->toBe(delCoordinador());
});

test('el administrador crea un rol nuevo, que nace sin casillas', function () {
    $this->actingAs($this->admin)
        ->post(route('admin.roles.store'), ['nombre' => '  Secretaría   académica '])
        ->assertRedirect(route('admin.roles.index'))
        ->assertSessionHas('roles_resultado.titulo', 'Se creó el rol «Secretaría académica», sin casillas marcadas.');

    $rol = Rol::where('nombre', 'secretaria_academica')->sole();

    expect($rol->descripcion)->toBe('Secretaría académica')
        ->and($rol->permisos)->toBeEmpty()
        ->and(BitacoraAuditoria::where('accion', 'crear_rol')->sole()->registro_id)->toBe($rol->id);

    $html = $this->actingAs($this->admin)
        ->get(route('admin.roles.index'))
        ->assertSeeInOrder(['Dirección de carrera', 'Secretaría académica', '0 personas', 'Eliminar', 'Administración del sistema'])
        ->getContent();

    expect(casillaMarcada($html, $rol, Permiso::SOLICITUDES_VER))->toBeFalse();
});

test('el nombre del rol nuevo se valida', function (string $nombre, string $mensaje) {
    Rol::create(['nombre' => 'secretaria_academica', 'descripcion' => 'Secretaría académica']);

    $this->actingAs($this->admin)
        ->from(route('admin.roles.index'))
        ->post(route('admin.roles.store'), ['nombre' => $nombre])
        ->assertSessionHasErrors(['nombre' => $mensaje]);

    expect(Rol::count())->toBe(5);
})->with([
    'vacío' => ['   ', 'Escribe el nombre del rol.'],
    'mismo nombre con otras mayúsculas y tildes' => ['SECRETARIA academica', 'Ya existe un rol llamado «SECRETARIA academica».'],
    'igual a un rol del sistema' => ['Director', 'Ya existe un rol llamado «Director».'],
    'sin letras ni números' => ['¡¡ !!', 'El nombre del rol debe tener letras o números.'],
    'muy largo' => [str_repeat('a', 61), 'El nombre del rol no puede superar 60 caracteres.'],
]);

test('un rol nuevo con casillas da acceso sin tocar el código', function () {
    $this->actingAs($this->admin)->post(route('admin.roles.store'), ['nombre' => 'Secretaría académica']);
    $rol = Rol::where('nombre', 'secretaria_academica')->sole();

    guardarCasillas($this->admin, ['secretaria_academica' => [Permiso::SOLICITUDES_VER]])->assertSessionHasNoErrors();

    $secretaria = usuarioConRol('secretaria_academica');
    $secretaria->carrerasACargo()->attach(Carrera::where('nombre', 'Ingeniería en Informática')->value('id'), ['cargo' => $rol->nombre]);
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($secretaria)->get(route('staff.practices.index'))->assertOk()->assertSee($solicitud->folio);

    // Puede ver, pero no tiene las casillas para cambiar el estado.
    $this->actingAs($secretaria)->post(route('staff.practices.approve', $solicitud))->assertForbidden();
});

test('se elimina un rol creado que nadie tiene', function () {
    $tutoria = Rol::create(['nombre' => 'tutoria', 'descripcion' => 'Tutoría']);
    $tutoria->permisos()->attach(Permiso::where('nombre', Permiso::SOLICITUDES_VER)->value('id'));

    $this->actingAs($this->admin)
        ->delete(route('admin.roles.destroy', $tutoria->id))
        ->assertRedirect(route('admin.roles.index'))
        ->assertSessionHas('roles_resultado.titulo', 'Se eliminó el rol «Tutoría».');

    expect(Rol::whereKey($tutoria->id)->exists())->toBeFalse()
        ->and(BitacoraAuditoria::where('accion', 'eliminar_rol')->sole()->detalle)
        ->toBe(['rol' => 'tutoria', 'nombre' => 'Tutoría', 'permisos' => [Permiso::SOLICITUDES_VER]]);
});

test('no se elimina un rol que alguien tiene ni uno del sistema', function () {
    $tutoria = Rol::create(['nombre' => 'tutoria', 'descripcion' => 'Tutoría']);
    usuarioConRol('tutoria');
    usuarioConRol('tutoria');

    $this->actingAs($this->admin)
        ->from(route('admin.roles.index'))
        ->delete(route('admin.roles.destroy', $tutoria->id))
        ->assertSessionHasErrors(['eliminar' => 'No se puede eliminar el rol «Tutoría»: 2 personas lo tienen. Primero quítaselo a cada una.']);

    $this->actingAs($this->admin)
        ->from(route('admin.roles.index'))
        ->delete(route('admin.roles.destroy', rolDelSistema(Rol::COORDINADOR)->id))
        ->assertSessionHasErrors(['eliminar' => 'El rol «Coordinación académica» es del sistema y no se puede eliminar.']);

    expect(Rol::whereKey($tutoria->id)->exists())->toBeTrue()
        ->and(casillasDe(Rol::COORDINADOR))->toBe(delCoordinador());

    // La pantalla no ofrece eliminarlos.
    $this->actingAs($this->admin)->get(route('admin.roles.index'))
        ->assertSee('2 personas')
        ->assertDontSee('eliminar-rol-', false);
});
