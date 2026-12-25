<?php

use App\Actions\AsignarSeccionTaller;
use App\Actions\ConformarEquipos;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Estado;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\Solicitud;

/*
| Sección del Taller de Integración de quienes lo cursan en forma individual, y de una vez
| para todos los que no tienen (app/Actions/AsignarSeccionTaller; HU-01 E2, HU-02 E2).
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    $this->secciones = app(AsignarSeccionTaller::class);
});

function seccionDe(Solicitud $solicitud): ?string
{
    return Inscrito::where('solicitud_id', $solicitud->id)->value('seccion');
}

test('asigna la sección a un estudiante individual con la práctica aprobada, y la quita con null', function () {
    $convencional = crearSolicitud(estudianteLlamado('Ana'), Modalidad::CONVENCIONAL, Estado::APROBADA);

    $this->secciones->aIndividual($convencional, '51');
    $asignada = seccionDe($convencional);

    $this->secciones->aIndividual($convencional, null);

    expect($asignada)->toBe('51')
        ->and(seccionDe($convencional))->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'asignar_seccion')->orderBy('id')->first()->detalle)->toBe([
            'estudiante' => 'Ana Prueba Taller',
            'solicitud' => $convencional->folio,
            'periodo' => 'T3-2026',
            'taller' => 'individual',
            'antes' => null,
            'despues' => '51',
        ]);
});

test('no asigna sección individual a la Clínica Tecnológica ni a una práctica sin aprobar', function (string $modalidad, string $estado) {
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, $estado);

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->secciones->aIndividual($solicitud, '51')))
        ->toBe('Aquí se asigna la sección a quienes cursan el Taller en forma individual, con la práctica aprobada. '
            .'La de la Clínica Tecnológica se asigna a su equipo.')
        ->and(Inscrito::count())->toBe(0);
})->with([
    'Clínica aprobada' => [Modalidad::CLINICA, Estado::APROBADA],
    'convencional en revisión' => [Modalidad::CONVENCIONAL, Estado::EN_REVISION],
]);

test('asigna de una vez la sección a los equipos y a los individuales que no tienen', function () {
    $ana = clinicaAprobadaDe('Ana');
    $beto = clinicaAprobadaDe('Beto');
    equipoDeTaller('Grupo 1', [$ana, $beto]);

    // Un integrante con sección y otro sin ella, y dos con secciones distintas: no se tocan.
    $carla = clinicaAprobadaDe('Carla');
    $dani = clinicaAprobadaDe('Dani');
    equipoDeTaller('Grupo 2', [$carla, $dani]);
    Inscrito::where('solicitud_id', $carla->id)->update(['seccion' => '51']);
    $gabi = clinicaAprobadaDe('Gabi');
    $hugo = clinicaAprobadaDe('Hugo');
    equipoDeTaller('Grupo 4', [$gabi, $hugo]);
    Inscrito::where('solicitud_id', $hugo->id)->update(['seccion' => '52']);
    Inscrito::where('solicitud_id', $gabi->id)->update(['seccion' => '51']);

    // Un equipo que ya tiene su sección.
    $eli = clinicaAprobadaDe('Eli');
    equipoDeTaller('Grupo 3', [$eli, clinicaAprobadaDe('Fabi')], seccion: '52');

    $sinSeccion = crearSolicitud(estudianteLlamado('Iris'), Modalidad::CONVENCIONAL, Estado::APROBADA);
    $conSeccion = crearSolicitud(estudianteLlamado('Juan'), Modalidad::EXPERIENCIA, Estado::APROBADA);
    Inscrito::create(['solicitud_id' => $conSeccion->id, 'seccion' => '52']);
    $clinicaSinEquipo = clinicaAprobadaDe('Kati');
    $deOtraCarrera = crearSolicitud(estudianteLlamado('Lalo', carrera: 'Técnico en Logística'), Modalidad::CONVENCIONAL, Estado::APROBADA);

    $resultado = $this->secciones->aTodosSinSeccion(
        periodoT3(),
        Carrera::where('nombre', 'Ingeniería en Informática')->value('id'),
        '53',
    );

    expect($resultado)->toBe(['equipos' => 1, 'integrantes' => 2, 'individuales' => 1, 'distintas' => ['Grupo 2', 'Grupo 4']])
        ->and([seccionDe($ana), seccionDe($beto)])->toBe(['53', '53'])
        ->and([seccionDe($carla), seccionDe($dani)])->toBe(['51', null])
        ->and([seccionDe($gabi), seccionDe($hugo)])->toBe(['51', '52'])
        ->and(seccionDe($eli))->toBe('52')
        ->and(seccionDe($sinSeccion))->toBe('53')
        ->and(seccionDe($conSeccion))->toBe('52')
        ->and(seccionDe($clinicaSinEquipo))->toBeNull()
        ->and(seccionDe($deOtraCarrera))->toBeNull();
});
