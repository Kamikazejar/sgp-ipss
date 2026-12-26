<?php

use App\Models\Carrera;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\Usuario;
use App\Support\InformeTaller;

/*
| El Taller de Integración de un periodo y una carrera (app/Support/InformeTaller; HU-03 E2, RF_13):
| cifras, pendientes, secciones y la planilla que descargan Coordinación y Dirección.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    $this->informatica = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
});

/**
 * El Taller del T3-2026 de Informática con un poco de todo: un equipo confirmado de 4 (excepción)
 * en la sección 52, uno de 1 sin sección, uno con secciones distintas, dos individuales (uno en
 * la 51 y otro sin sección) y una persona de la Clínica sin equipo.
 */
function tallerConPendientes(): array
{
    $grupo1 = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto'), clinicaAprobadaDe('Carla'), clinicaAprobadaDe('Gabi')], GrupoTrabajo::CONFIRMADO, '52');
    $grupo2 = equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Dani')]);
    $grupo3 = equipoDeTaller('Grupo 3', [clinicaAprobadaDe('Eli'), $fabi = clinicaAprobadaDe('Fabi')], seccion: '51');
    $fabi->inscrito->update(['seccion' => '52']);

    $hugo = crearSolicitud(estudianteLlamado('Hugo'), Modalidad::CONVENCIONAL, Estado::APROBADA);
    Inscrito::create(['solicitud_id' => $hugo->id, 'grupo_id' => null, 'seccion' => '51']);
    $iris = crearSolicitud(estudianteLlamado('Iris'), Modalidad::EXPERIENCIA, Estado::APROBADA);
    $juan = clinicaAprobadaDe('Juan');

    // No cursan el Taller de Informática del T3-2026: otra carrera, sin aprobar o rechazada.
    clinicaAprobadaDe('Kati', 'Técnico en Logística');
    crearSolicitud(estudianteLlamado('Luis'), Modalidad::CLINICA, Estado::EN_REVISION);
    crearSolicitud(estudianteLlamado('Mara'), Modalidad::CONVENCIONAL, Estado::RECHAZADA);

    return compact('grupo1', 'grupo2', 'grupo3', 'hugo', 'iris', 'juan');
}

/** La planilla como filas de celdas, sin el BOM. */
function filasDelInforme(InformeTaller $informe): array
{
    return array_map(fn (string $linea) => str_getcsv($linea, ';', '"', ''), explode("\n", rtrim(substr($informe->csv(), 3), "\n")));
}

test('cuenta quién cursa el Taller y separa los equipos por estado, tamaño y sección', function () {
    $taller = tallerConPendientes();
    $informe = InformeTaller::de(periodoT3(), $this->informatica);
    $nombres = fn ($grupos) => $grupos->pluck('nombre')->all();

    expect($informe->totalEstudiantes())->toBe(10)
        ->and($informe->enEquipo())->toBe(7)
        ->and($informe->individuales->map(fn ($solicitud) => $solicitud->estudiante->usuario->nombre)->all())->toBe(['Hugo', 'Iris'])
        ->and($informe->sinEquipo->pluck('id')->all())->toBe([$taller['juan']->id])
        ->and($nombres($informe->grupos))->toBe(['Grupo 1', 'Grupo 2', 'Grupo 3'])
        ->and($nombres($informe->confirmados()))->toBe(['Grupo 1'])
        ->and($nombres($informe->enFormacion()))->toBe(['Grupo 2', 'Grupo 3'])
        ->and($nombres($informe->excepciones()))->toBe(['Grupo 1'])
        ->and($nombres($informe->bajoMinimo()))->toBe(['Grupo 2'])
        ->and($nombres($informe->seccionesDistintas()))->toBe(['Grupo 3'])
        // Dani (sin sección), Eli y Fabi (secciones distintas) e Iris (individual sin sección).
        ->and($informe->sinSeccion())->toBe(4);
});

test('lista lo que falta para cerrar el Taller, con quién está afectado en cada punto', function () {
    $taller = tallerConPendientes();
    $juan = $taller['juan']->load('estudiante');
    $informe = InformeTaller::de(periodoT3(), $this->informatica);
    $pendientes = $informe->pendientes();

    expect(array_map(fn (array $pendiente) => [$pendiente['texto'], array_column($pendiente['detalle'], 'texto')], $pendientes))->toBe([
        ['1 estudiante de la Clínica Tecnológica sin equipo.', ["Juan Prueba Taller · {$juan->estudiante->rut} · solicitud N.º {$juan->folio}"]],
        ['2 equipos sin confirmar: Grupo 2 y Grupo 3.', [
            'Grupo 2: 1 de 3 integrantes (Dani Prueba Taller).',
            'Grupo 3: 2 de 3 integrantes (Eli Prueba Taller y Fabi Prueba Taller).',
        ]],
        ['Con menos de 2 integrantes: Grupo 2.', ['Grupo 2: 1 integrante (Dani Prueba Taller), le falta 1.']],
        ['4 estudiantes sin sección.', [
            'Grupo 2: Dani Prueba Taller.',
            'Grupo 3: Eli Prueba Taller y Fabi Prueba Taller.',
            'Iris Prueba Taller (Taller individual).',
        ]],
        ['Con integrantes en secciones distintas: Grupo 3.', ['Grupo 3: Eli Prueba Taller (51) y Fabi Prueba Taller (52).']],
    ])
        ->and($pendientes[0]['ayuda'])->toBe('Ubícalos en un equipo: uno por uno o, cerrada la inscripción, con «Repartir automáticamente».')
        ->and($pendientes[2]['ayuda'])->toBe('No se pueden confirmar hasta tener al menos 2: súmales estudiantes sin equipo o mueve a sus integrantes a otro equipo.')
        // Cada punto lleva al equipo o a la solicitud, para abrirlo en «Equipos».
        ->and($pendientes[0]['detalle'][0]['solicitud']->is($taller['juan']))->toBeTrue()
        ->and($pendientes[0]['detalle'][0]['grupo'])->toBeNull()
        ->and($pendientes[1]['detalle'][0]['grupo']->is($taller['grupo2']))->toBeTrue()
        ->and($pendientes[1]['detalle'][0]['solicitud'])->toBeNull()
        ->and($pendientes[3]['detalle'][2]['solicitud']->is($taller['iris']))->toBeTrue()
        ->and(InformeTaller::integrantes($informe->grupos[1], conSeccion: true))->toBe('Dani Prueba Taller (sin sección)');
});

test('ordena las secciones, la 51 antes que la 52, y deja al final a quienes no tienen sección', function () {
    tallerConPendientes();
    $secciones = InformeTaller::de(periodoT3(), $this->informatica)->secciones();

    expect(array_map(fn (array $seccion) => [
        $seccion['seccion'],
        $seccion['asignatura'],
        $seccion['filas']->map(fn (array $fila) => $fila['solicitud']->estudiante->usuario->nombre.($fila['grupo'] ? " ({$fila['grupo']->nombre})" : ''))->all(),
    ], $secciones))->toBe([
        ['51', 'T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL', ['Hugo']],
        ['52', 'T3-26-(52)-TALLER DE INTEGRACIÓN PROFESIONAL', ['Ana (Grupo 1)', 'Beto (Grupo 1)', 'Carla (Grupo 1)', 'Gabi (Grupo 1)']],
        [null, null, ['Dani (Grupo 2)', 'Eli (Grupo 3)', 'Fabi (Grupo 3)', 'Iris']],
    ])
        // Los correos de la sección, para pegarlos en el grupo de Teams.
        ->and(InformeTaller::correos($secciones[1]['filas']))
        ->toBe(Usuario::whereIn('nombre', ['Ana', 'Beto', 'Carla', 'Gabi'])->orderBy('nombre')->pluck('email')->join('; '));
});

test('la planilla para Excel lleva una fila por estudiante, en el orden del informe y con los de la Clínica sin equipo al final', function () {
    $taller = tallerConPendientes();
    $hugo = $taller['hugo']->load('estudiante.usuario');
    $informe = InformeTaller::de(periodoT3(), $this->informatica);
    $filas = filasDelInforme($informe);

    expect($informe->csv())->toStartWith("\xEF\xBB\xBF")
        ->and($filas[0])->toBe(InformeTaller::COLUMNAS)
        ->and(array_column(array_slice($filas, 1), 6))->toBe([
            'Hugo Prueba Taller',
            'Ana Prueba Taller', 'Beto Prueba Taller', 'Carla Prueba Taller', 'Gabi Prueba Taller',
            'Dani Prueba Taller', 'Eli Prueba Taller', 'Fabi Prueba Taller', 'Iris Prueba Taller',
            'Juan Prueba Taller',
        ])
        ->and($filas[1])->toBe([
            '51', 'T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL', 'Individual', '', 'Individual',
            'Taller de Integración + Práctica Convencional', 'Hugo Prueba Taller',
            $hugo->estudiante->rut, $hugo->estudiante->usuario->email, $hugo->folio,
        ])
        ->and(array_slice($filas[2], 0, 6))->toBe(['52', 'T3-26-(52)-TALLER DE INTEGRACIÓN PROFESIONAL', 'Grupo 1', 'Confirmado', 'Grupal', 'Clínica Tecnológica (Taller de Integración)'])
        ->and(array_slice($filas[6], 0, 5))->toBe(['', '', 'Grupo 2', 'En formación', 'Grupal'])
        ->and(array_slice($filas[9], 0, 6))->toBe(['', '', 'Individual', '', 'Individual', 'Taller de Integración + Convalidación Experiencia Profesional'])
        ->and(array_slice($filas[10], 0, 5))->toBe(['', '', 'Sin equipo', '', 'Grupal'])
        ->and($informe->nombreArchivo())->toBe('informe-taller-T3-2026-ingenieria-en-informatica.csv');
});

test('un nombre que empieza como una fórmula no se vuelve fórmula al abrir la planilla', function (string $inicio) {
    crearSolicitud(estudianteLlamado($inicio.'Ana'), Modalidad::CONVENCIONAL, Estado::APROBADA);

    expect(filasDelInforme(InformeTaller::de(periodoT3(), $this->informatica))[1][6])->toBe("'{$inicio}Ana Prueba Taller");
})->with(['=', '+', '-', '@']);

test('sin nadie en el Taller no hay pendientes y la planilla solo trae los encabezados', function () {
    $informe = InformeTaller::de(periodoT3(), $this->informatica);

    expect($informe->totalEstudiantes())->toBe(0)
        ->and($informe->sinSeccion())->toBe(0)
        ->and($informe->pendientes())->toBe([])
        ->and($informe->secciones())->toBe([])
        ->and($informe->csv())->toBe("\xEF\xBB\xBFSección;Asignatura;Equipo;\"Estado del equipo\";Taller;Modalidad;Estudiante;RUT;Correo;Solicitud\n");
});
