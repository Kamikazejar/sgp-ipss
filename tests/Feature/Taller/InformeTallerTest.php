<?php

use App\Actions\ConformarEquipos;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Support\InformeTaller;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/*
| Informe del Taller de Integración y sección de quienes lo cursan en forma individual, para
| Coordinación y Dirección (casilla «equipos.gestionar»). Hoy: 15-10-2026, con el T3-2026 en curso.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->coordinador = coordinadorDe('Ingeniería en Informática');
    $this->informatica = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
});

/** Un estudiante con nombre conocido («Ana Prueba Taller», ana@estudiante.ipss.cl) y su solicitud. */
function alumnoDelTaller(
    string $nombre,
    string $modalidad = Modalidad::CLINICA,
    string $carrera = 'Ingeniería en Informática',
    string $estado = Estado::APROBADA,
    ?PeriodoAcademico $periodo = null,
): Solicitud {
    $solicitud = crearSolicitud(crearEstudiante($carrera), $modalidad, $estado, $periodo);

    $solicitud->estudiante->usuario->update([
        'nombre' => $nombre,
        'apellido_paterno' => 'Prueba',
        'apellido_materno' => 'Taller',
        'email' => strtolower($nombre).'@estudiante.ipss.cl',
    ]);

    return $solicitud->fresh();
}

function equipoEnSeccion(string $nombre, ?string $seccion, string $estado, Solicitud ...$integrantes): GrupoTrabajo
{
    $grupo = GrupoTrabajo::create([
        'periodo_id' => $integrantes[0]->periodo_id,
        'carrera_id' => $integrantes[0]->estudiante->carrera_id,
        'nombre' => $nombre,
        'estado' => $estado,
    ]);

    foreach ($integrantes as $solicitud) {
        Inscrito::create(['solicitud_id' => $solicitud->id, 'grupo_id' => $grupo->id, 'seccion' => $seccion]);
    }

    return $grupo;
}

/**
 * Informática, T3-2026: Grupo 1 confirmado en la sección 51 (entraron Carla, Ana y Bruno),
 * Grupo 2 en formación con Diego y sin sección, Grupo 3 confirmado en la 52 con 4 (excepción),
 * Elena (convencional) en la 51, Felipe (convalidación) sin sección y Gabriela (Clínica) sin
 * equipo. No entran: otra carrera, una solicitud en revisión y otro periodo.
 *
 * @return array<string, Solicitud>
 */
function tallerDePrueba(): array
{
    $s = [];

    foreach (['Ana', 'Bruno', 'Carla', 'Diego', 'Gabriela', 'Hugo', 'Ines', 'Juan', 'Karen'] as $nombre) {
        $s[strtolower($nombre)] = alumnoDelTaller($nombre);
    }

    equipoEnSeccion('Grupo 1', '51', GrupoTrabajo::CONFIRMADO, $s['carla'], $s['ana'], $s['bruno']);
    equipoEnSeccion('Grupo 2', null, GrupoTrabajo::EN_FORMACION, $s['diego']);
    equipoEnSeccion('Grupo 3', '52', GrupoTrabajo::CONFIRMADO, $s['hugo'], $s['ines'], $s['juan'], $s['karen']);

    $s['elena'] = alumnoDelTaller('Elena', Modalidad::CONVENCIONAL);
    Inscrito::create(['solicitud_id' => $s['elena']->id, 'seccion' => '51']);
    $s['felipe'] = alumnoDelTaller('Felipe', Modalidad::EXPERIENCIA);

    $otroPeriodo = PeriodoAcademico::create([
        'anio' => 2027, 'trimestre' => 1, 'apertura_inscripcion' => '2026-12-01', 'cierre_inscripcion' => '2027-01-06',
        'fecha_inicio' => '2027-01-11', 'fecha_fin' => '2027-03-27', 'activo' => false,
    ]);

    alumnoDelTaller('Lorena', Modalidad::CLINICA, 'Técnico en Logística');
    alumnoDelTaller('Mario', Modalidad::CONVENCIONAL, estado: Estado::EN_REVISION);
    alumnoDelTaller('Nora', Modalidad::CONVENCIONAL, periodo: $otroPeriodo);

    return $s;
}

/** @return list<list<string>> las filas de la planilla (sin el BOM), ya separadas en columnas. */
function filasDePlanilla(string $contenido): array
{
    return array_map(
        fn (string $linea) => str_getcsv($linea, ';', '"', ''),
        explode("\n", trim(substr($contenido, 3))),
    );
}

test('el informe es para quien gestiona equipos, y se llega desde Equipos y desde el panel', function () {
    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertOk()
        ->assertSee('Informe del Taller de Integración');
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get(route('staff.teams.report'))->assertOk();
    $this->actingAs(crearEstudiante()->usuario)->get(route('staff.teams.report'))->assertForbidden();
    $this->actingAs(crearEstudiante()->usuario)->get(route('staff.teams.download', ['periodo' => periodoT3()->id, 'carrera' => $this->informatica->id]))->assertForbidden();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee(e(route('staff.teams.report', ['periodo' => periodoT3()->id, 'carrera' => $this->informatica->id])), false)
        ->assertSee('Informe del Taller →');

    $this->actingAs($this->coordinador)->get(route('staff.dashboard'))
        ->assertSee(route('staff.teams.report'), false)
        ->assertSee('› Informe del Taller', false);
});

test('muestra quién está en cada sección, en equipo o individual, con las cifras y lo que falta resolver', function () {
    tallerDePrueba();

    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertOk()
        ->assertSeeInOrder([
            'Estudiantes en el Taller', '<dd>11</dd>', 'Secciones', '<dd>2</dd>', 'Equipos', '<dd>3</dd>', '2 confirmados',
            'En equipo', '<dd>8</dd>', 'Individuales', '<dd>2</dd>', 'Sin equipo', '<dd>1</dd>', 'Sin sección', '<dd>2</dd>',
            'Excepciones', '<dd>1</dd>',
        ], false)
        ->assertSeeInOrder([
            'Por resolver',
            '1 estudiante de la Clínica Tecnológica sin equipo.',
            '1 equipo sin confirmar: Grupo 2.',
            'Con menos de 2 integrantes: Grupo 2.',
            '2 estudiantes sin sección.',
            'Excepciones',
            'Grupo 3: 4 integrantes, sobre el máximo de 3.',
        ])
        ->assertSeeInOrder([
            'Sección 51', '4 estudiantes: 1 equipo y 1 individual', 'T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL',
            'Grupo 1', 'Ana Prueba Taller', 'ana@estudiante.ipss.cl', 'Grupo 1', 'Bruno Prueba Taller', 'Grupo 1', 'Carla Prueba Taller',
            'Individual', 'Elena Prueba Taller',
            'ana@estudiante.ipss.cl; bruno@estudiante.ipss.cl; carla@estudiante.ipss.cl; elena@estudiante.ipss.cl',
            'Sección 52', 'T3-26-(52)-TALLER DE INTEGRACIÓN PROFESIONAL', 'Hugo Prueba Taller', 'Karen Prueba Taller',
            'Sin sección', 'Todavía no tienen sección', 'Grupo 2', '(en formación)', 'Diego Prueba Taller', 'Individual', 'Felipe Prueba Taller',
            'Clínica Tecnológica: sin equipo', 'Gabriela Prueba Taller',
        ])
        ->assertDontSee('Lorena Prueba Taller')
        ->assertDontSee('Mario Prueba Taller')
        ->assertDontSee('Nora Prueba Taller');
});

test('sin pendientes lo dice, y sin estudiantes aprobados no ofrece la planilla', function () {
    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertSee('Todavía no hay estudiantes con la práctica aprobada en Ingeniería en Informática para el periodo T3-2026.')
        ->assertDontSee('Descargar planilla');

    equipoEnSeccion('Grupo 1', '51', GrupoTrabajo::CONFIRMADO, alumnoDelTaller('Ana'), alumnoDelTaller('Bruno'));
    Inscrito::create(['solicitud_id' => alumnoDelTaller('Elena', Modalidad::EMPRENDIMIENTO)->id, 'seccion' => '51']);

    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertSee('Nada: todos están en una sección y los equipos están confirmados.')
        ->assertSee('Descargar planilla (.csv)')
        ->assertSee('Se descarga un archivo .csv, una fila por estudiante: ábrelo con Excel.')
        ->assertDontSee('Clínica Tecnológica: sin equipo');
});

test('la planilla trae una fila por estudiante, en el orden del informe y lista para Excel', function () {
    $s = tallerDePrueba();

    $respuesta = $this->actingAs($this->coordinador)
        ->get(route('staff.teams.download', ['periodo' => periodoT3()->id, 'carrera' => $this->informatica->id]));

    $respuesta->assertOk()->assertDownload('informe-taller-T3-2026-ingenieria-en-informatica.csv');
    expect($respuesta->headers->get('content-type'))->toContain('text/csv');

    $contenido = $respuesta->streamedContent();
    $filas = filasDePlanilla($contenido);
    $fila = fn (Solicitud $solicitud, string $seccion, string $equipo, string $estado, string $taller) => [
        $seccion,
        $seccion === '' ? '' : "T3-26-({$seccion})-TALLER DE INTEGRACIÓN PROFESIONAL",
        $equipo,
        $estado,
        $taller,
        $solicitud->modalidad->nombre,
        $solicitud->estudiante->usuario->nombre_completo,
        $solicitud->estudiante->rut,
        $solicitud->estudiante->usuario->email,
        (string) $solicitud->folio,
    ];

    expect($contenido)->toStartWith("\xEF\xBB\xBF")
        ->and($filas)->toHaveCount(12)
        ->and($filas[0])->toBe(InformeTaller::COLUMNAS)
        ->and($filas[1])->toBe($fila($s['ana'], '51', 'Grupo 1', 'Confirmado', 'Grupal'))
        ->and($filas[4])->toBe($fila($s['elena'], '51', 'Individual', '', 'Individual'))
        ->and($filas[5])->toBe($fila($s['hugo'], '52', 'Grupo 3', 'Confirmado', 'Grupal'))
        ->and($filas[9])->toBe($fila($s['diego'], '', 'Grupo 2', 'En formación', 'Grupal'))
        ->and($filas[10])->toBe($fila($s['felipe'], '', 'Individual', '', 'Individual'))
        ->and($filas[11])->toBe($fila($s['gabriela'], '', 'Sin equipo', '', 'Grupal'));
});

test('la planilla no deja fórmulas de Excel y solo se descarga para las carreras a cargo', function () {
    $ana = alumnoDelTaller('Ana', Modalidad::CONVENCIONAL);
    $ana->estudiante->usuario->update(['nombre' => '=HYPERLINK("x")']);

    $contenido = $this->actingAs($this->coordinador)
        ->get(route('staff.teams.download', ['periodo' => periodoT3()->id, 'carrera' => $this->informatica->id]))
        ->streamedContent();

    expect(filasDePlanilla($contenido)[1][6])->toBe("'=HYPERLINK(\"x\") Prueba Taller");

    $logistica = Carrera::where('nombre', 'Técnico en Logística')->firstOrFail();
    $this->actingAs($this->coordinador)
        ->get(route('staff.teams.download', ['periodo' => periodoT3()->id, 'carrera' => $logistica->id]))
        ->assertNotFound();
    $this->actingAs($this->coordinador)->get(route('staff.teams.download'))->assertRedirect();
});

test('Coordinación asigna la sección a un estudiante individual, que la ve en «Mi equipo»', function () {
    $elena = alumnoDelTaller('Elena', Modalidad::CONVENCIONAL);
    $volver = route('staff.teams.index', ['periodo' => $elena->periodo_id, 'carrera' => $elena->estudiante->carrera_id]);

    $this->actingAs($elena->estudiante->usuario)->get(route('student.team.show'))
        ->assertSee('Coordinación te asignará la sección del Taller.');

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSeeInOrder(['en Taller individual', 'Taller individual', 'Elena Prueba Taller', $elena->modalidad->nombre, 'Guardar']);

    $this->actingAs($this->coordinador)->put(route('staff.teams.individual-section', $elena), ['seccion' => '51'])
        ->assertRedirect($volver)
        ->assertSessionHas('equipos_resultado', 'Elena Prueba Taller: sección 51 asignada.');

    expect($elena->fresh()->inscrito)->grupo_id->toBeNull()->seccion->toBe('51')
        ->and(BitacoraAuditoria::where('accion', 'asignar_seccion')->sole()->detalle)
        ->toMatchArray(['estudiante' => 'Elena Prueba Taller', 'taller' => 'individual', 'antes' => null, 'despues' => '51']);

    $this->actingAs($elena->estudiante->usuario)->get(route('student.team.show'))
        ->assertSee('Asignatura: <strong>T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL</strong>', false);

    $this->actingAs($this->coordinador)->put(route('staff.teams.individual-section', $elena), ['seccion' => 'A-1'])
        ->assertSessionHasErrorsIn('seccion_solicitud_'.$elena->id, ['seccion' => 'La sección lleva solo letras y números, por ejemplo 51.']);

    $this->actingAs($this->coordinador)->put(route('staff.teams.individual-section', $elena), ['seccion' => ''])
        ->assertSessionHas('equipos_resultado', 'Elena Prueba Taller: se quitó la sección.');

    expect($elena->fresh()->inscrito->seccion)->toBeNull();
});

test('la sección individual es solo para estudiantes individuales aprobados de sus carreras', function () {
    $clinica = alumnoDelTaller('Gabriela');
    $enRevision = alumnoDelTaller('Mario', Modalidad::CONVENCIONAL, estado: Estado::EN_REVISION);
    $deOtraCarrera = alumnoDelTaller('Lorena', Modalidad::CONVENCIONAL, 'Técnico en Logística');

    foreach ([$clinica, $enRevision] as $solicitud) {
        $this->actingAs($this->coordinador)->put(route('staff.teams.individual-section', $solicitud), ['seccion' => '51'])
            ->assertSessionHasErrors(ConformarEquipos::ERROR);
    }

    $this->actingAs($this->coordinador)->put(route('staff.teams.individual-section', $deOtraCarrera), ['seccion' => '51'])
        ->assertNotFound();

    expect(Inscrito::count())->toBe(0);
});

test('asigna una sección de una vez a los equipos y estudiantes individuales que no tienen', function () {
    $s = tallerDePrueba();
    $olga = alumnoDelTaller('Olga');
    $pablo = alumnoDelTaller('Pablo');
    equipoEnSeccion('Grupo 4', '53', GrupoTrabajo::EN_FORMACION, $olga, $pablo);
    Inscrito::where('solicitud_id', $pablo->id)->update(['seccion' => null]);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Sección para quienes no tienen')
        ->assertSee('4 estudiantes en un equipo o en Taller individual')
        ->assertSee('Asignar a quienes no tienen</button>', false);

    $asignar = fn (string $seccion) => $this->actingAs($this->coordinador)->put(route('staff.teams.sections'), [
        'periodo' => periodoT3()->id,
        'carrera' => $this->informatica->id,
        'seccion' => $seccion,
    ]);

    $asignar('60')
        ->assertSessionHas('equipos_resultado', 'Sección 60 asignada a 1 equipo (1 estudiante) y a 1 estudiante individual.')
        ->assertSessionHas('equipos_avisos', ['El Grupo 4 no cambió: sus integrantes tienen secciones distintas. Guarda una para todo el equipo.']);

    $seccionDe = fn (Solicitud $solicitud) => $solicitud->fresh()->inscrito?->seccion;

    expect(array_map($seccionDe, [$s['diego'], $s['felipe'], $s['ana'], $s['hugo'], $s['elena'], $olga, $pablo]))
        ->toBe(['60', '60', '51', '52', '51', '53', null])
        ->and($s['gabriela']->fresh()->inscrito)->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'asignar_seccion')->count())->toBe(2);

    $asignar('60')->assertSessionHas('equipos_resultado', 'No se cambió nada.');

    Inscrito::where('solicitud_id', $pablo->id)->update(['seccion' => '53']);
    $asignar('60')->assertSessionHas('equipos_resultado', 'Todos los equipos y estudiantes individuales ya tenían sección: no se cambió nada.');

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))->assertDontSee('Sección para quienes no tienen');

    $asignar('')->assertSessionHasErrorsIn('seccion_todos', ['seccion' => 'Escribe la sección, por ejemplo 51.']);

    $logistica = Carrera::where('nombre', 'Técnico en Logística')->firstOrFail();
    $this->actingAs($this->coordinador)
        ->put(route('staff.teams.sections'), ['periodo' => periodoT3()->id, 'carrera' => $logistica->id, 'seccion' => '60'])
        ->assertNotFound();
});

test('cada punto por resolver despliega su detalle, con enlaces al equipo o al estudiante en Equipos', function () {
    $s = tallerDePrueba();
    $equipos = route('staff.teams.index', ['periodo' => periodoT3()->id, 'carrera' => $this->informatica->id]);
    $grupo = fn (string $nombre) => GrupoTrabajo::where('nombre', $nombre)->sole();

    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertSeeInOrder([
            '1 estudiante de la Clínica Tecnológica sin equipo.', 'aria-label="Ver el detalle"',
            'Ubícalos en un equipo', $equipos.'#sin-equipo-'.$s['gabriela']->id, 'Gabriela Prueba Taller · '.$s['gabriela']->estudiante->rut,
            '1 equipo sin confirmar: Grupo 2.',
            $equipos.'#equipo-'.$grupo('Grupo 2')->id, 'Grupo 2: 1 de 3 integrantes (Diego Prueba Taller).',
            'Con menos de 2 integrantes: Grupo 2.', 'Grupo 2: 1 integrante (Diego Prueba Taller), le falta 1.',
            '2 estudiantes sin sección.', 'Grupo 2: Diego Prueba Taller.',
            $equipos.'#individual-'.$s['felipe']->id, 'Felipe Prueba Taller (Taller individual).',
            'Se resuelve en', $equipos, '«Equipos»',
            'Excepciones', 'Grupo 3: 4 integrantes, sobre el máximo de 3.',
            $equipos.'#equipo-'.$grupo('Grupo 3')->id, 'Grupo 3: Hugo Prueba Taller, Ines Prueba Taller, Juan Prueba Taller y Karen Prueba Taller.',
        ]);

    // En «Sin sección», el equipo y «Individual» llevan a donde se asigna la sección.
    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertSeeInOrder([
            'Sin sección', 'Haz clic en el equipo',
            $equipos.'#equipo-'.$grupo('Grupo 2')->id, 'Grupo 2</a>', 'Diego Prueba Taller',
            $equipos.'#individual-'.$s['felipe']->id, 'Individual</a>', 'Felipe Prueba Taller',
        ], false);

    // En las secciones ya asignadas, el equipo no es un enlace.
    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertDontSee(e($equipos).'#equipo-'.$grupo('Grupo 1')->id, false);

    // Y en «Equipos» están los destinos de esos enlaces.
    $this->actingAs($this->coordinador)->get($equipos)
        ->assertSee('id="equipo-'.$grupo('Grupo 2')->id.'"', false)
        ->assertSee('id="individual-'.$s['felipe']->id.'"', false)
        ->assertSee('id="sin-equipo-'.$s['gabriela']->id.'"', false);
});

test('el detalle de las secciones distintas muestra la de cada integrante', function () {
    $olga = alumnoDelTaller('Olga');
    $pablo = alumnoDelTaller('Pablo');
    equipoEnSeccion('Grupo 4', '53', GrupoTrabajo::CONFIRMADO, $olga, $pablo);
    Inscrito::where('solicitud_id', $pablo->id)->update(['seccion' => null]);

    $this->actingAs($this->coordinador)->get(route('staff.teams.report'))
        ->assertSeeInOrder([
            'Con integrantes en secciones distintas: Grupo 4.',
            'Todo el equipo va en la misma sección.',
            'Grupo 4: Olga Prueba Taller (53) y Pablo Prueba Taller (sin sección).',
        ]);
});
