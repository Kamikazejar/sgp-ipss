<?php

use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/*
| Periodos académicos: los crea y les cambia las fechas quien tenga la casilla
| "periodos.gestionar" (de inicio, Dirección y Coordinación) y el administrador.
| T3-2026 del seeder: inscripción 12-08 al 25-09, trimestre 05-10 al 20-12.
| Hoy, en estas pruebas: 08-12-2026 (el T3-2026 está en curso).
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));

    $this->coordinador = coordinadorDe('Ingeniería en Informática');
});

/** Fechas del T1-2027 que se usan para crear un periodo válido (la inscripción abre hoy). */
function fechasT1(array $cambios = []): array
{
    return [
        'apertura_inscripcion' => '2026-12-08',
        'cierre_inscripcion' => '2026-12-31',
        'fecha_inicio' => '2027-01-11',
        'fecha_fin' => '2027-03-27',
        ...$cambios,
    ];
}

/** Fechas del T2-2027, después del T1-2027. */
function fechasT2(array $cambios = []): array
{
    return [
        'apertura_inscripcion' => '2027-03-01',
        'cierre_inscripcion' => '2027-03-31',
        'fecha_inicio' => '2027-04-12',
        'fecha_fin' => '2027-06-26',
        ...$cambios,
    ];
}

function periodoGuardado(int $trimestre, array $fechas, int $anio = 2027): PeriodoAcademico
{
    return PeriodoAcademico::create(['anio' => $anio, 'trimestre' => $trimestre, ...$fechas, 'activo' => false]);
}

function crearPeriodo(Usuario $quien, array $datos): TestResponse
{
    return test()->actingAs($quien)->from(route('staff.periods.create'))->post(route('staff.periods.store'), $datos);
}

function editarPeriodo(Usuario $quien, PeriodoAcademico $periodo, array $datos): TestResponse
{
    return test()->actingAs($quien)->from(route('staff.periods.edit', $periodo))->put(route('staff.periods.update', $periodo), $datos);
}

/** Las fechas actuales del periodo, como las envía el formulario. */
function fechasDe(PeriodoAcademico $periodo): array
{
    return collect(PeriodoAcademico::FECHAS)->map(fn ($etiqueta, string $campo) => $periodo->{$campo}->toDateString())->all();
}

test('la casilla viene marcada de inicio para Dirección y Coordinación, y no para el estudiante', function () {
    $this->get(route('staff.periods.index'))->assertRedirect(route('login'));

    expect(Permiso::where('nombre', Permiso::PERIODOS_GESTIONAR)->firstOrFail()->roles()->pluck('nombre')->all())
        ->toEqualCanonicalizing([Rol::DIRECTOR, Rol::COORDINADOR]);

    $this->actingAs($this->coordinador)->get(route('staff.periods.index'))->assertOk();
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get(route('staff.periods.index'))->assertOk();
    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))->get(route('staff.periods.index'))->assertOk();

    $estudiante = crearEstudiante()->usuario;
    $this->actingAs($estudiante)->get(route('staff.periods.index'))->assertForbidden();
    $this->actingAs($estudiante)->get(route('staff.periods.create'))->assertForbidden();
    crearPeriodo($estudiante, ['anio' => 2027, 'trimestre' => 1, ...fechasT1()])->assertForbidden();
    editarPeriodo($estudiante, periodoT3(), fechasDe(periodoT3()))->assertForbidden();

    expect(PeriodoAcademico::count())->toBe(1);
});

test('sin la casilla, la coordinación ya no entra ni ve el menú', function () {
    Rol::where('nombre', Rol::COORDINADOR)->firstOrFail()->permisos()
        ->detach(Permiso::where('nombre', Permiso::PERIODOS_GESTIONAR)->value('id'));

    $this->actingAs($this->coordinador)->get(route('staff.periods.index'))->assertForbidden();
    editarPeriodo($this->coordinador, periodoT3(), fechasDe(periodoT3()))->assertForbidden();

    $this->actingAs($this->coordinador)->get(route('staff.dashboard'))->assertDontSee(route('staff.periods.index'));
});

test('el menú y el panel llevan a los periodos', function () {
    $this->actingAs($this->coordinador)->get(route('staff.dashboard'))
        ->assertSee(route('staff.periods.index'), false)
        ->assertSee('› Periodos', false);
});

test('la lista muestra cada periodo con sus dos rangos, dónde va hoy y sus solicitudes', function () {
    crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);

    $this->actingAs($this->coordinador)->get(route('staff.periods.index'))
        ->assertSeeInOrder([
            'T3-2026', '12/08/2026 al 25/09/2026', '05/10/2026 al 20/12/2026', 'En curso', '1',
            route('staff.periods.edit', periodoT3()), 'Editar fechas →',
        ], false)
        ->assertDontSee('INSCRIPCION_ABIERTA_DEMO');
});

test('dónde va el periodo cambia con la fecha de hoy', function (string $hoy, string $estado) {
    $this->travelTo(now()->parse($hoy)->setTime(10, 0));

    expect(periodoT3()->estadoHoy()[1])->toBe($estado);
})->with([
    ['2026-08-11', 'Próximo'],
    ['2026-08-12', 'Inscripción abierta'],
    ['2026-09-25', 'Inscripción abierta'],
    ['2026-09-26', 'Inscripción cerrada, por iniciar'],
    ['2026-10-05', 'En curso'],
    ['2026-12-20', 'En curso'],
    ['2026-12-21', 'Terminado'],
]);

test('en la demostración local con la inscripción abierta, la lista lo advierte', function () {
    config(['sgp.inscripcion_abierta_demo' => true]);
    app()->detectEnvironment(fn () => 'local');

    $this->actingAs($this->coordinador)->get(route('staff.periods.index'))
        ->assertSee('INSCRIPCION_ABIERTA_DEMO');
});

test('«Nuevo periodo» propone el trimestre siguiente al último, en el año actual o el siguiente', function () {
    $this->actingAs($this->coordinador)->get(route('staff.periods.create'))
        ->assertOk()
        ->assertSeeInOrder(['<select id="anio" name="anio" required>', '<option value="2026" >2026</option>',
            '<option value="2027" selected>2027</option>', '</select>'], false)
        ->assertDontSee('<option value="2028"', false)
        ->assertSee('Este año o el siguiente. Para uno más adelante, pídeselo al administrador.')
        ->assertSee('<option value="1" selected>Trimestre 1</option>', false)
        ->assertSee('name="apertura_inscripcion" min="2026-12-08"', false);

    periodoGuardado(1, fechasT1());

    $this->actingAs($this->coordinador)->get(route('staff.periods.create'))
        ->assertSee('<option value="2027" selected>2027</option>', false)
        ->assertSee('<option value="2" selected>Trimestre 2</option>', false);

    // El administrador escribe el año: cualquiera desde el actual.
    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))->get(route('staff.periods.create'))
        ->assertSee('name="anio" min="2026" max="2100" required value="2027"', false)
        ->assertDontSee('<select id="anio"', false);
});

test('Dirección y Coordinación crean periodos de este año o del siguiente; el administrador, también más adelante', function () {
    $fechas2030 = ['apertura_inscripcion' => '2029-12-03', 'cierre_inscripcion' => '2029-12-28', 'fecha_inicio' => '2030-01-14', 'fecha_fin' => '2030-03-29'];

    crearPeriodo($this->coordinador, ['anio' => 2030, 'trimestre' => 1, ...$fechas2030])
        ->assertSessionHasErrors(['anio' => 'Puedes crear periodos de este año o del siguiente (2026 o 2027): para uno más adelante, pídeselo al administrador.']);

    crearPeriodo(usuarioConRol(Rol::ADMINISTRADOR), ['anio' => 2030, 'trimestre' => 1, ...$fechas2030])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('periodos_resultado.titulo', 'Periodo T1-2030 creado.');

    expect(PeriodoAcademico::where(['anio' => 2030, 'trimestre' => 1])->exists())->toBeTrue();
});

test('se crea un periodo, queda en la bitácora y recibe las inscripciones en sus fechas', function () {
    crearPeriodo($this->coordinador, ['anio' => 2027, 'trimestre' => 1, ...fechasT1()])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.periods.index'))
        ->assertSessionHas('periodos_resultado', [
            'titulo' => 'Periodo T1-2027 creado.',
            'detalle' => [
                'Inscripción de solicitudes: del 08/12/2026 al 31/12/2026.',
                'Trimestre académico: del 11/01/2027 al 27/03/2027.',
            ],
        ]);

    $periodo = PeriodoAcademico::where(['anio' => 2027, 'trimestre' => 1])->sole();

    expect(fechasDe($periodo))->toBe(fechasT1())
        ->and($periodo->activo)->toBeFalse()
        ->and(BitacoraAuditoria::where('accion', 'crear_periodo')->sole()->only(['usuario_id', 'entidad', 'registro_id', 'detalle']))->toBe([
            'usuario_id' => $this->coordinador->id,
            'entidad' => 'periodos_academicos',
            'registro_id' => $periodo->id,
            'detalle' => ['periodo' => 'T1-2027', ...fechasT1()],
        ])
        // Hoy (08-12-2026) abre la inscripción del T1-2027: las solicitudes nuevas van ahí.
        ->and(PeriodoAcademico::conInscripcionAbiertaHoy()->is($periodo))->toBeTrue();
});

test('las fechas deben ir en orden, no ser pasadas, y la inscripción cerrar antes de que empiece el trimestre', function (array $datos, string $campo, string $mensaje) {
    crearPeriodo($this->coordinador, ['anio' => 2027, 'trimestre' => 1, ...fechasT1($datos)])
        ->assertRedirect(route('staff.periods.create'))
        ->assertSessionHasErrors([$campo => $mensaje]);

    expect(PeriodoAcademico::count())->toBe(1);
})->with([
    'apertura pasada' => [['apertura_inscripcion' => '2026-12-07'], 'apertura_inscripcion', 'La fecha «Apertura de la inscripción» no puede ser anterior a hoy.'],
    'año anterior' => [['anio' => 2025], 'anio', 'No se crean periodos de años anteriores: el año debe ser 2026 o posterior.'],
    'trimestre que empieza el año anterior' => [['cierre_inscripcion' => '2026-12-10', 'fecha_inicio' => '2026-12-28'], 'fecha_inicio',
        'El trimestre del periodo T1-2027 debe empezar y terminar en 2027.'],
    'trimestre que termina años después' => [['fecha_fin' => '2031-03-27'], 'fecha_fin', 'El trimestre del periodo T1-2027 debe empezar y terminar en 2027.'],
    'cierre antes de la apertura' => [['apertura_inscripcion' => '2026-12-15', 'cierre_inscripcion' => '2026-12-10'], 'cierre_inscripcion',
        'El cierre de la inscripción no puede ser antes de su apertura.'],
    'inscripción que cierra el día que empieza el trimestre' => [['cierre_inscripcion' => '2027-01-11'], 'fecha_inicio',
        'La inscripción debe cerrar antes de que empiece el trimestre: el inicio del trimestre tiene que ser posterior al cierre de la inscripción.'],
    'inscripción que cierra con el trimestre empezado' => [['cierre_inscripcion' => '2027-01-20'], 'fecha_inicio',
        'La inscripción debe cerrar antes de que empiece el trimestre: el inicio del trimestre tiene que ser posterior al cierre de la inscripción.'],
    'fin antes del inicio' => [['fecha_fin' => '2027-01-10'], 'fecha_fin', 'El fin del trimestre tiene que ser posterior a su inicio.'],
    'sin fecha' => [['fecha_inicio' => ''], 'fecha_inicio', 'Indica la fecha: Inicio del trimestre.'],
    'fecha inválida' => [['apertura_inscripcion' => '01-12-2026'], 'apertura_inscripcion', 'La fecha «Apertura de la inscripción» no es válida.'],
]);

test('no se repite un periodo ni se cruza con otro', function (array $datos, string $campo, string $mensaje) {
    periodoGuardado(1, fechasT1());

    crearPeriodo($this->coordinador, $datos)->assertSessionHasErrors([$campo => $mensaje]);

    expect(PeriodoAcademico::count())->toBe(2);
})->with([
    'el mismo trimestre y año' => [['anio' => 2027, 'trimestre' => 1, ...fechasT2()], 'trimestre',
        'El periodo T1-2027 ya existe: cambia sus fechas desde la lista de periodos.'],
    'inscripción que se cruza' => [['anio' => 2027, 'trimestre' => 2, ...fechasT2(['apertura_inscripcion' => '2026-12-20'])], 'cierre_inscripcion',
        'La inscripción se cruza con la del periodo T1-2027 (del 08/12/2026 al 31/12/2026): no se sabría a qué periodo va una solicitud nueva.'],
    'trimestre que se cruza' => [['anio' => 2027, 'trimestre' => 2, ...fechasT2(['apertura_inscripcion' => '2027-01-01', 'cierre_inscripcion' => '2027-01-05',
        'fecha_inicio' => '2027-03-01'])], 'fecha_fin', 'El trimestre se cruza con el del periodo T1-2027 (del 11/01/2027 al 27/03/2027).'],
    'trimestre en curso que se cruza' => [['anio' => 2026, 'trimestre' => 2, 'apertura_inscripcion' => '2026-12-09', 'cierre_inscripcion' => '2026-12-10',
        'fecha_inicio' => '2026-12-15', 'fecha_fin' => '2026-12-30'], 'fecha_fin', 'El trimestre se cruza con el del periodo T3-2026 (del 05/10/2026 al 20/12/2026).'],
    'trimestre que no existe' => [['anio' => 2027, 'trimestre' => 4, ...fechasT2()], 'trimestre', 'El trimestre debe ser 1, 2 o 3.'],
]);

test('las aperturas e inicios quedan fijos desde ese día; los cierres y fines, desde el día siguiente', function (string $hoy, array $editables) {
    $this->travelTo(now()->parse($hoy)->setTime(10, 0));

    expect(periodoT3()->fechasEditables())->toBe($editables);
})->with([
    'antes de abrir la inscripción' => ['2026-08-11', ['apertura_inscripcion', 'cierre_inscripcion', 'fecha_inicio', 'fecha_fin']],
    'el día que abre' => ['2026-08-12', ['cierre_inscripcion', 'fecha_inicio', 'fecha_fin']],
    'el día que cierra' => ['2026-09-25', ['cierre_inscripcion', 'fecha_inicio', 'fecha_fin']],
    'el día siguiente al cierre' => ['2026-09-26', ['fecha_inicio', 'fecha_fin']],
    'el día que empieza el trimestre' => ['2026-10-05', ['fecha_fin']],
    'el último día del trimestre' => ['2026-12-20', ['fecha_fin']],
    'terminado' => ['2026-12-21', []],
]);

test('en el periodo en curso solo se cambia el fin del trimestre, y la bitácora guarda el antes y el después', function () {
    $periodo = periodoT3();

    $this->actingAs($this->coordinador)->get(route('staff.periods.edit', $periodo))
        ->assertOk()
        ->assertSee('Fechas del periodo T3-2026')
        ->assertSeeInOrder(['12/08/2026', 'Ya pasó: no se puede cambiar.', '25/09/2026', 'Ya pasó: no se puede cambiar.',
            '05/10/2026', 'Ya pasó: no se puede cambiar.', 'name="fecha_fin" min="2026-12-08" required value="2026-12-20"'], false)
        ->assertDontSee('name="apertura_inscripcion"', false)
        ->assertDontSee('name="fecha_inicio"', false)
        ->assertDontSee('name="anio"', false);

    // Lo que llegue en las fechas ya cumplidas (o en el año) se ignora.
    editarPeriodo($this->coordinador, $periodo, [
        ...fechasDe($periodo), 'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-12-23', 'anio' => 2030, 'trimestre' => 1,
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.periods.index'))
        ->assertSessionHas('periodos_resultado', [
            'titulo' => 'Fechas del periodo T3-2026 actualizadas.',
            'detalle' => ['Fin del trimestre: 20/12/2026 → 23/12/2026.'],
        ]);

    expect($periodo->fresh()->only(['anio', 'trimestre']))->toBe(['anio' => 2026, 'trimestre' => 3])
        ->and(fechasDe($periodo->fresh()))->toBe([...fechasDe($periodo), 'fecha_fin' => '2026-12-23'])
        ->and(BitacoraAuditoria::where('accion', 'editar_periodo')->sole()->detalle)->toBe([
            'periodo' => 'T3-2026',
            'fecha_fin' => ['antes' => '2026-12-20', 'despues' => '2026-12-23'],
        ]);
});

test('una fecha que se puede cambiar no puede quedar en el pasado', function () {
    editarPeriodo($this->coordinador, periodoT3(), [...fechasDe(periodoT3()), 'fecha_fin' => '2026-12-07'])
        ->assertSessionHasErrors(['fecha_fin' => 'La fecha «Fin del trimestre» no puede ser anterior a hoy.']);

    expect(periodoT3()->fecha_fin->toDateString())->toBe('2026-12-20');
});

test('al cambiar el inicio del trimestre, avisa que los recordatorios del RTM final lo siguen', function () {
    $t1 = periodoGuardado(1, fechasT1());

    editarPeriodo($this->coordinador, $t1, fechasT1(['fecha_inicio' => '2027-01-18']))
        ->assertSessionHas('periodos_resultado.detalle', [
            'Inicio del trimestre: 11/01/2027 → 18/01/2027.',
            'Los recordatorios del RTM final que aún no se envían saldrán el nuevo inicio del trimestre, el 18/01/2027 a las 08:00.',
        ]);
});

test('un periodo terminado se puede ver, pero no tiene nada que guardar', function () {
    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));

    $this->actingAs($this->coordinador)->get(route('staff.periods.index'))->assertSee('Ver fechas →');

    $this->actingAs($this->coordinador)->get(route('staff.periods.edit', periodoT3()))
        ->assertSee('Este periodo ya terminó: sus fechas no se pueden cambiar.')
        ->assertDontSee('Guardar fechas')
        ->assertDontSee('type="date"', false);

    editarPeriodo($this->coordinador, periodoT3(), [...fechasDe(periodoT3()), 'fecha_fin' => '2027-01-05'])
        ->assertSessionHas('periodos_resultado.titulo', 'No había cambios en las fechas del periodo T3-2026.');

    expect(periodoT3()->fecha_fin->toDateString())->toBe('2026-12-20');
});

test('guardar sin cambiar nada no deja registro', function () {
    editarPeriodo($this->coordinador, periodoT3(), fechasDe(periodoT3()))
        ->assertSessionHas('periodos_resultado.titulo', 'No había cambios en las fechas del periodo T3-2026.');

    expect(BitacoraAuditoria::where('accion', 'editar_periodo')->count())->toBe(0);
});

test('al editar, la validación no compara el periodo consigo mismo, pero sí con los demás', function () {
    $t1 = periodoGuardado(1, fechasT1());
    $t2 = periodoGuardado(2, fechasT2());

    editarPeriodo($this->coordinador, $t1, fechasT1(['cierre_inscripcion' => '2027-01-05']))->assertSessionHasNoErrors();

    editarPeriodo($this->coordinador, $t2, fechasT2(['apertura_inscripcion' => '2026-12-20']))
        ->assertSessionHasErrors(['cierre_inscripcion' => 'La inscripción se cruza con la del periodo T1-2027 (del 08/12/2026 al 05/01/2027): '
            .'no se sabría a qué periodo va una solicitud nueva.']);

    editarPeriodo($this->coordinador, $t1, fechasT1(['cierre_inscripcion' => '2027-01-15']))
        ->assertSessionHasErrors('fecha_inicio');

    expect(fechasDe($t2->fresh()))->toBe(fechasT2())
        ->and($t1->fresh()->cierre_inscripcion->toDateString())->toBe('2027-01-05');
});

test('el formulario de edición avisa cuántas solicitudes tiene el periodo', function () {
    crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->coordinador)->get(route('staff.periods.edit', periodoT3()))
        ->assertSeeInOrder(['Este periodo tiene 2 solicitudes;', 'cambiar las fechas no las mueve de periodo.']);
});

test('al poner hoy en una fecha, Dirección y Coordinación ven que quedará fija; el administrador no', function () {
    $this->actingAs($this->coordinador)->get(route('staff.periods.create'))
        ->assertSeeInOrder([
            'name="apertura_inscripcion"', 'x-show="valor === &#039;2026-12-08&#039;"',
            'Con la fecha de hoy, queda fija apenas guardes: después solo', 'el administrador podrá cambiarla.',
            'name="cierre_inscripcion"', 'Con la fecha de hoy, queda fija desde mañana',
        ], false);

    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))->get(route('staff.periods.create'))
        ->assertDontSee('Con la fecha de hoy, queda fija');
});

test('el administrador corrige una fecha que ya pasó, con las demás reglas de orden', function () {
    $admin = usuarioConRol(Rol::ADMINISTRADOR);
    $periodo = periodoT3();

    $this->actingAs($admin)->get(route('staff.periods.edit', $periodo))
        ->assertSee('Como administrador, puedes corregir cualquier fecha')
        ->assertSee('name="apertura_inscripcion" required value="2026-08-12"', false)
        ->assertSee('Ya pasó: como administrador puedes corregirla.')
        ->assertDontSee('min="2026-12-08"', false);

    editarPeriodo($admin, $periodo, [...fechasDe($periodo), 'apertura_inscripcion' => '2026-08-13'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('periodos_resultado.detalle', ['Apertura de la inscripción: 12/08/2026 → 13/08/2026.']);

    editarPeriodo($admin, $periodo, [...fechasDe($periodo->fresh()), 'cierre_inscripcion' => '2026-08-01'])
        ->assertSessionHasErrors(['cierre_inscripcion' => 'El cierre de la inscripción no puede ser antes de su apertura.']);

    editarPeriodo($admin, $periodo, [...fechasDe($periodo->fresh()), 'fecha_fin' => '2027-01-08'])
        ->assertSessionHasErrors(['fecha_fin' => 'El trimestre del periodo T3-2026 debe empezar y terminar en 2026.']);

    expect($periodo->fresh()->apertura_inscripcion->toDateString())->toBe('2026-08-13')
        ->and(BitacoraAuditoria::where('accion', 'editar_periodo')->sole()->usuario_id)->toBe($admin->id);

    // Un periodo terminado sigue editable para él.
    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));
    $this->actingAs($admin)->get(route('staff.periods.index'))->assertSee('Editar fechas →')->assertDontSee('Ver fechas →');
});

test('el administrador elimina un periodo que nadie usa, y queda en la bitácora', function () {
    $admin = usuarioConRol(Rol::ADMINISTRADOR);
    $t1 = periodoGuardado(1, fechasT1());

    $this->actingAs($admin)->get(route('staff.periods.edit', $t1))
        ->assertSee('Nadie lo usa todavía')
        ->assertSee('¿Eliminar el periodo T1-2027?')
        ->assertSee('name="_method" value="DELETE"', false);

    $this->actingAs($admin)->delete(route('staff.periods.destroy', $t1))
        ->assertRedirect(route('staff.periods.index'))
        ->assertSessionHas('periodos_resultado', ['titulo' => 'Periodo T1-2027 eliminado.', 'detalle' => []]);

    expect(PeriodoAcademico::find($t1->id))->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'eliminar_periodo')->sole()->only(['usuario_id', 'registro_id', 'detalle']))->toBe([
            'usuario_id' => $admin->id,
            'registro_id' => $t1->id,
            'detalle' => ['periodo' => 'T1-2027', ...fechasT1()],
        ]);
});

test('Dirección y Coordinación no eliminan periodos', function () {
    $t1 = periodoGuardado(1, fechasT1());

    $this->actingAs($this->coordinador)->get(route('staff.periods.edit', $t1))
        ->assertDontSee('Eliminar periodo')
        ->assertDontSee('name="_method" value="DELETE"', false);

    $this->actingAs($this->coordinador)->delete(route('staff.periods.destroy', $t1))->assertForbidden();

    expect(PeriodoAcademico::find($t1->id))->not->toBeNull();
});

test('no se elimina un periodo con solicitudes o con grupos de la Clínica', function () {
    $admin = usuarioConRol(Rol::ADMINISTRADOR);
    crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);

    $this->actingAs($admin)->get(route('staff.periods.edit', periodoT3()))
        ->assertSee('No se puede eliminar: tiene 1 solicitud.')
        ->assertDontSee('¿Eliminar el periodo');

    $this->actingAs($admin)->from(route('staff.periods.edit', periodoT3()))->delete(route('staff.periods.destroy', periodoT3()))
        ->assertRedirect(route('staff.periods.edit', periodoT3()))
        ->assertSessionHasErrors(['eliminar' => 'No se puede eliminar el periodo T3-2026: tiene 1 solicitud.']);

    $t1 = periodoGuardado(1, fechasT1());
    DB::table('grupos_trabajo')->insert(['periodo_id' => $t1->id, 'carrera_id' => crearEstudiante()->carrera_id, 'nombre' => 'Grupo 1', 'created_at' => now(), 'updated_at' => now()]);

    $this->actingAs($admin)->delete(route('staff.periods.destroy', $t1))
        ->assertSessionHasErrors(['eliminar' => 'No se puede eliminar el periodo T1-2027: tiene grupos de la Clínica Tecnológica.']);

    expect(PeriodoAcademico::count())->toBe(2)
        ->and(BitacoraAuditoria::where('accion', 'eliminar_periodo')->count())->toBe(0);
});
