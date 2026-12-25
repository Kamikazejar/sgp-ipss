<?php

use App\Actions\ConformarEquipos;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\Solicitud;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/*
| Equipos de la Clínica Tecnológica (app/Actions/ConformarEquipos; HU-03 E2, RF_13). Se llama a
| la acción directamente. El T3-2026 de los catálogos tiene la inscripción del 12-08 al
| 25-09-2026 y el trimestre del 05-10 al 20-12-2026.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->equipos = app(ConformarEquipos::class);
    $this->informatica = Carrera::where('nombre', 'Ingeniería en Informática')->value('id');
});

/** El equipo en que está ahora la solicitud (null: en ninguno). */
function equipoActualDe(Solicitud $solicitud): ?string
{
    return Inscrito::where('solicitud_id', $solicitud->id)->first()?->grupo?->nombre;
}

function conInscripcionCerrada(): void
{
    test()->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
}

// ----- Estudiante -----

test('el estudiante crea su equipo, que se llama «Grupo 1», y queda en la bitácora', function () {
    enInscripcionAbierta();
    $ana = clinicaAprobadaDe('Ana');

    $grupo = $this->equipos->crear($ana);

    expect($grupo->nombre)->toBe('Grupo 1')
        ->and($grupo->estado)->toBe(GrupoTrabajo::EN_FORMACION)
        ->and(equipoActualDe($ana))->toBe('Grupo 1')
        ->and(BitacoraAuditoria::where('accion', 'crear_equipo')->sole()->detalle)->toBe([
            'equipo' => 'Grupo 1',
            'periodo' => 'T3-2026',
            'estudiante' => 'Ana Prueba Taller',
            'solicitud' => $ana->folio,
        ]);
});

test('solo forma equipo quien tiene aprobada la Clínica Tecnológica', function (string $modalidad, string $estado) {
    enInscripcionAbierta();
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, $estado);
    $grupo = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Beto')]);
    $mensaje = 'Solo los estudiantes con la Clínica Tecnológica aprobada forman equipos.';

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->crear($solicitud)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($solicitud, $grupo)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($solicitud, 'nuevo')))
        ->toBe('Solo los estudiantes con la Clínica Tecnológica aprobada van en un equipo.')
        ->and(GrupoTrabajo::count())->toBe(1);
})->with([
    'Clínica en revisión' => [Modalidad::CLINICA, Estado::EN_REVISION],
    'convencional aprobada' => [Modalidad::CONVENCIONAL, Estado::APROBADA],
]);

test('quien ya está en un equipo no crea otro ni se une a otro', function () {
    enInscripcionAbierta();
    $ana = clinicaAprobadaDe('Ana');
    $grupo1 = equipoDeTaller('Grupo 1', [$ana]);
    $grupo2 = equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Beto')]);

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->crear($ana)))
        ->toBe('Ya estás en el Grupo 1: sal de ese equipo antes de crear otro.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($ana, $grupo1)))
        ->toBe('Ya estás en el Grupo 1.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($ana, $grupo2)))
        ->toBe('Ya estás en el Grupo 1: sal de ese equipo antes de unirte a otro.')
        ->and(GrupoTrabajo::count())->toBe(2);
});

test('se une a un equipo en formación con cupo y toma la sección de sus integrantes', function () {
    enInscripcionAbierta();
    $grupo = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto')], seccion: '51');
    $carla = clinicaAprobadaDe('Carla');

    $this->equipos->unirse($carla, $grupo);

    $inscrito = Inscrito::where('solicitud_id', $carla->id)->sole();

    expect($inscrito->grupo_id)->toEqual($grupo->id)
        ->and($inscrito->seccion)->toBe('51')
        ->and(BitacoraAuditoria::where('accion', 'unirse_equipo')->sole()->detalle['estudiante'])->toBe('Carla Prueba Taller');
});

test('no se une a un equipo lleno, confirmado o de otra carrera', function () {
    enInscripcionAbierta();
    $lleno = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto'), clinicaAprobadaDe('Carla')]);
    $confirmado = equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Dani'), clinicaAprobadaDe('Eli')], GrupoTrabajo::CONFIRMADO);
    $deLogistica = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Fabi', 'Técnico en Logística')]);
    $gabi = clinicaAprobadaDe('Gabi');

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($gabi, $lleno)))
        ->toBe('El Grupo 1 ya tiene 3 integrantes, el máximo.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($gabi, $confirmado)))
        ->toBe('El Grupo 2 ya fue confirmado por coordinación: no recibe más integrantes.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($gabi, $deLogistica)))
        ->toBe('El Grupo 1 es de otra carrera o de otro periodo.')
        ->and(equipoActualDe($gabi))->toBeNull();
});

test('sale de su equipo; el equipo que queda vacío se borra', function () {
    enInscripcionAbierta();
    $ana = clinicaAprobadaDe('Ana');
    $beto = clinicaAprobadaDe('Beto');
    $carla = clinicaAprobadaDe('Carla');
    equipoDeTaller('Grupo 1', [$ana, $beto]);
    equipoDeTaller('Grupo 2', [$carla]);

    expect($this->equipos->salir($ana)->nombre)->toBe('Grupo 1')
        ->and($this->equipos->salir($carla)->nombre)->toBe('Grupo 2');

    expect(equipoActualDe($ana))->toBeNull()
        ->and(equipoActualDe($beto))->toBe('Grupo 1')
        ->and(GrupoTrabajo::pluck('nombre')->all())->toBe(['Grupo 1'])
        ->and(BitacoraAuditoria::where('accion', 'salir_equipo')->count())->toBe(2);
});

test('no sale sin equipo, de un equipo confirmado ni después del cierre de la inscripción', function () {
    enInscripcionAbierta();
    $ana = clinicaAprobadaDe('Ana');
    $beto = clinicaAprobadaDe('Beto');
    $dani = clinicaAprobadaDe('Dani');
    equipoDeTaller('Grupo 1', [$beto, clinicaAprobadaDe('Carla')], GrupoTrabajo::CONFIRMADO);
    equipoDeTaller('Grupo 2', [$dani, clinicaAprobadaDe('Eli')]);

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->salir($ana)))
        ->toBe('No estás en un equipo.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->salir($beto)))
        ->toBe('El Grupo 1 ya fue confirmado: para salir, habla con coordinación.');

    $this->travelTo(now()->setDate(2026, 9, 26)->setTime(10, 0));

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->salir($dani)))
        ->toBe('La inscripción del T3-2026 cerró el 25/09/2026: para cambiarte de equipo, habla con coordinación.')
        ->and(equipoActualDe($dani))->toBe('Grupo 2');
});

test('cerrada la inscripción, el estudiante ya no crea un equipo ni se une a uno', function () {
    conInscripcionCerrada();
    $ana = clinicaAprobadaDe('Ana');
    $grupo = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Beto')]);
    $mensaje = 'La inscripción del T3-2026 cerró el 25/09/2026: Coordinación te ubicará en un equipo.';

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->crear($ana)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->unirse($ana, $grupo)))->toBe($mensaje);
});

// ----- Coordinación o Dirección -----

test('Coordinación mueve a un estudiante a otro equipo, a uno nuevo y fuera de todo equipo', function () {
    conInscripcionCerrada();
    $ana = clinicaAprobadaDe('Ana');
    equipoDeTaller('Grupo 1', [$ana, clinicaAprobadaDe('Beto')]);
    $grupo2 = equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Carla')]);

    expect($this->equipos->mover($ana, $grupo2)->nombre)->toBe('Grupo 2')
        ->and($this->equipos->mover($ana, 'nuevo')->nombre)->toBe('Grupo 3')
        ->and($this->equipos->mover($ana, null))->toBeNull();

    // El Grupo 3 quedó vacío al sacarla y se borró.
    expect(equipoActualDe($ana))->toBeNull()
        ->and(GrupoTrabajo::orderBy('id')->pluck('nombre')->all())->toBe(['Grupo 1', 'Grupo 2'])
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->orderBy('id')->get()
            ->map(fn (BitacoraAuditoria $fila) => [$fila->detalle['desde'], $fila->detalle['hacia']])->all())
        ->toBe([['Grupo 1', 'Grupo 2'], ['Grupo 2', 'Grupo 3'], ['Grupo 3', null]]);
});

test('Coordinación no mueve al mismo equipo, desde o hacia uno confirmado, ni a uno de otra carrera', function () {
    conInscripcionCerrada();
    $ana = clinicaAprobadaDe('Ana');
    $beto = clinicaAprobadaDe('Beto');
    $grupo1 = equipoDeTaller('Grupo 1', [$ana, clinicaAprobadaDe('Carla')]);
    $confirmado = equipoDeTaller('Grupo 2', [$beto, clinicaAprobadaDe('Dani')], GrupoTrabajo::CONFIRMADO);
    $deLogistica = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Eli', 'Técnico en Logística')]);
    $sinEquipo = clinicaAprobadaDe('Fabi');

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($ana, $grupo1)))
        ->toBe('Ya está en el Grupo 1.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($ana, $confirmado)))
        ->toBe('El Grupo 2 está confirmado: reábrelo para sumar integrantes.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($beto, 'nuevo')))
        ->toBe('El Grupo 2 está confirmado: reábrelo para cambiar sus integrantes.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($ana, $deLogistica)))
        ->toBe('El Grupo 1 es de otra carrera o de otro periodo.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($sinEquipo, null)))
        ->toBe('No está en un equipo.')
        ->and(equipoActualDe($ana))->toBe('Grupo 1');
});

test('a un equipo lleno solo entra, marcando «Excepción», quien quedó solo y sin equipos con cupo', function () {
    conInscripcionCerrada();
    $lleno = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto'), clinicaAprobadaDe('Carla')]);
    $dani = clinicaAprobadaDe('Dani');

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($dani, $lleno)))
        ->toBe('El Grupo 1 ya tiene 3 integrantes. Si corresponde, marca «Excepción» para sumar uno más.');

    expect($this->equipos->mover($dani, $lleno, excepcion: true)->nombre)->toBe('Grupo 1')
        ->and($lleno->integrantes()->count())->toBe(4)
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->sole()->detalle['excepcion'])->toBeTrue();

    // Nunca pasa de uno sobre el máximo.
    $eli = clinicaAprobadaDe('Eli');

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($eli, $lleno, excepcion: true)))
        ->toBe('El Grupo 1 ya tiene 4 integrantes: con la «Excepción», un equipo llega como máximo a 4.');
});

test('la «Excepción» no corresponde si otro equipo todavía tiene cupo', function () {
    conInscripcionCerrada();
    $lleno = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto'), clinicaAprobadaDe('Carla')]);
    equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Dani'), clinicaAprobadaDe('Eli')]);
    $fabi = clinicaAprobadaDe('Fabi');

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($fabi, $lleno, excepcion: true)))
        ->toBe('El Grupo 1 ya tiene 3 integrantes, el máximo. El Grupo 2 todavía tiene cupo. '
            .'La «Excepción» es solo para quien quedó solo y no tiene ningún equipo con cupo.')
        ->and(equipoActualDe($fabi))->toBeNull();
});

test('motivoSinExcepcion dice por qué no corresponde la «Excepción», o null si corresponde', function () {
    conInscripcionCerrada();
    $ana = clinicaAprobadaDe('Ana');
    $hugo = clinicaAprobadaDe('Hugo');
    equipoDeTaller('Grupo 1', [$ana, clinicaAprobadaDe('Beto')]);
    equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Carla'), clinicaAprobadaDe('Dani'), clinicaAprobadaDe('Eli')]);
    equipoDeTaller('Grupo 3', [clinicaAprobadaDe('Fabi'), clinicaAprobadaDe('Gabi')], GrupoTrabajo::CONFIRMADO);
    equipoDeTaller('Grupo 4', [$hugo]);

    $grupos = GrupoTrabajo::withCount('integrantes')->orderBy('id')->get()->keyBy('nombre');
    $soloLlenos = collect([$grupos['Grupo 2'], $grupos['Grupo 4']]);

    expect(ConformarEquipos::motivoSinExcepcion($ana, $grupos['Grupo 1'], $grupos, 0))
        ->toBe('Ana Prueba Taller está en el Grupo 1, con más integrantes.')
        ->and(ConformarEquipos::motivoSinExcepcion($hugo, $grupos['Grupo 4'], $grupos, 0))
        ->toBe('El Grupo 1 todavía tiene cupo.')
        ->and(ConformarEquipos::motivoSinExcepcion($hugo, $grupos['Grupo 4'], collect([$grupos['Grupo 2'], $grupos['Grupo 3'], $grupos['Grupo 4']]), 0))
        ->toBe('El Grupo 3 todavía tiene cupo: está confirmado, reábrelo para sumar integrantes.')
        ->and(ConformarEquipos::motivoSinExcepcion($hugo, $grupos['Grupo 4'], $soloLlenos, 1))
        ->toBe('Hay otro estudiante sin equipo: pueden formar uno entre los dos.')
        ->and(ConformarEquipos::motivoSinExcepcion($hugo, $grupos['Grupo 4'], $soloLlenos, 3))
        ->toBe('Hay 3 estudiantes más sin equipo: pueden formar equipos entre ellos.')
        // Hugo es el único de su equipo, el otro está lleno y nadie más está sin equipo: le corresponde.
        ->and(ConformarEquipos::motivoSinExcepcion($hugo, $grupos['Grupo 4'], $soloLlenos, 0))->toBeNull();
});

test('reparte a quienes no tienen equipo: completa el mínimo, llena los cupos y forma equipos nuevos de 3', function () {
    conInscripcionCerrada();
    equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana')]);
    equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Beto'), clinicaAprobadaDe('Carla')]);
    equipoDeTaller('Grupo 3', [clinicaAprobadaDe('Dani'), clinicaAprobadaDe('Eli')], GrupoTrabajo::CONFIRMADO);

    // Se crean en desorden: el reparto va por nombre.
    $sinEquipo = collect(['Kati', 'Fabi', 'Juan', 'Gabi', 'Iris', 'Hugo'])
        ->mapWithKeys(fn (string $nombre) => [$nombre => clinicaAprobadaDe($nombre)]);
    $deOtraCarrera = clinicaAprobadaDe('Lalo', 'Técnico en Logística');

    expect($this->equipos->repartir(periodoT3(), $this->informatica))->toBe([
        'existentes' => 3,
        'nuevos' => ['Grupo 4' => 3],
        'sinUbicar' => [],
        'bajoMinimo' => [],
        'confirmadosConCupo' => [],
    ]);

    expect($sinEquipo->map(fn (Solicitud $solicitud) => equipoActualDe($solicitud))->sortKeys()->all())->toBe([
        'Fabi' => 'Grupo 1',
        'Gabi' => 'Grupo 1',
        'Hugo' => 'Grupo 2',
        'Iris' => 'Grupo 4',
        'Juan' => 'Grupo 4',
        'Kati' => 'Grupo 4',
    ])
        ->and(equipoActualDe($deOtraCarrera))->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->get()->every(fn (BitacoraAuditoria $fila) => $fila->detalle['reparto'] === true))->toBeTrue()
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->count())->toBe(6);
});

test('con un cupo libre y dos personas sin equipo, el reparto forma un equipo de 2 en vez de dejar a una sola', function () {
    conInscripcionCerrada();
    equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto')]);
    $fabi = clinicaAprobadaDe('Fabi');
    $gabi = clinicaAprobadaDe('Gabi');

    expect($this->equipos->repartir(periodoT3(), $this->informatica))->toBe([
        'existentes' => 0,
        'nuevos' => ['Grupo 2' => 2],
        'sinUbicar' => [],
        'bajoMinimo' => [],
        'confirmadosConCupo' => [],
    ])
        ->and(equipoActualDe($fabi))->toBe('Grupo 2')
        ->and(equipoActualDe($gabi))->toBe('Grupo 2');
});

test('quien queda solo y sin cupo sigue sin equipo, y el reparto dice qué equipos confirmados tienen cupo', function () {
    conInscripcionCerrada();
    equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto'), clinicaAprobadaDe('Carla')]);
    equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Dani'), clinicaAprobadaDe('Eli')], GrupoTrabajo::CONFIRMADO);
    $fabi = clinicaAprobadaDe('Fabi');

    expect($this->equipos->repartir(periodoT3(), $this->informatica))->toBe([
        'existentes' => 0,
        'nuevos' => [],
        'sinUbicar' => ['Fabi Prueba Taller'],
        'bajoMinimo' => [],
        'confirmadosConCupo' => ['Grupo 2'],
    ])
        ->and(equipoActualDe($fabi))->toBeNull();
});

test('el reparto avisa de un equipo bajo el mínimo que no tuvo con quién completarse', function () {
    conInscripcionCerrada();
    equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana')]);

    expect($this->equipos->repartir(periodoT3(), $this->informatica)['bajoMinimo'])->toBe(['Grupo 1']);
});

test('el reparto espera el cierre de la inscripción', function () {
    enInscripcionAbierta();

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->repartir(periodoT3(), $this->informatica)))
        ->toBe('Los estudiantes forman sus equipos hasta el 25/09/2026, cierre de la inscripción: después podrás repartir a quienes sigan sin equipo.');
});

test('divide a los que quedan en equipos nuevos de 3, con uno o dos de 2 cuando no calza', function (int $cantidad, array $tamanos) {
    expect(ConformarEquipos::tamanosDeEquiposNuevos($cantidad))->toBe($tamanos);
})->with([
    [0, []],
    [1, []],
    [2, [2]],
    [3, [3]],
    [4, [2, 2]],
    [5, [3, 2]],
    [6, [3, 3]],
    [7, [3, 2, 2]],
    [8, [3, 3, 2]],
]);

test('Coordinación confirma un equipo de 2 o más y lo reabre', function () {
    conInscripcionCerrada();
    $grupo = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto')]);

    $this->equipos->confirmar($grupo);

    expect($grupo->fresh()->estado)->toBe(GrupoTrabajo::CONFIRMADO)
        ->and(BitacoraAuditoria::where('accion', 'confirmar_equipo')->sole()->detalle)
        ->toBe(['equipo' => 'Grupo 1', 'periodo' => 'T3-2026', 'integrantes' => 2])
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->confirmar($grupo)))
        ->toBe('El Grupo 1 ya estaba confirmado.');

    $this->equipos->reabrir($grupo);

    expect($grupo->fresh()->estado)->toBe(GrupoTrabajo::EN_FORMACION)
        ->and(BitacoraAuditoria::where('accion', 'reabrir_equipo')->count())->toBe(1)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->reabrir($grupo)))
        ->toBe('El Grupo 1 no está confirmado.');
});

test('no confirma un equipo con menos de 2 integrantes', function () {
    conInscripcionCerrada();
    $deUno = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana')]);
    $vacio = GrupoTrabajo::create(['periodo_id' => periodoT3()->id, 'carrera_id' => $this->informatica, 'nombre' => 'Grupo 2']);

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->confirmar($deUno)))
        ->toBe('El Grupo 1 tiene 1 integrante: un equipo necesita al menos 2.')
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->confirmar($vacio)))
        ->toBe('El Grupo 2 tiene 0 integrantes: un equipo necesita al menos 2.');
});

test('asigna la misma sección a todo el equipo, también confirmado, y la quita con null', function () {
    conInscripcionCerrada();
    $grupo = equipoDeTaller('Grupo 1', [clinicaAprobadaDe('Ana'), clinicaAprobadaDe('Beto')], GrupoTrabajo::CONFIRMADO, '51');

    $this->equipos->asignarSeccion($grupo, '52');
    $secciones = Inscrito::where('grupo_id', $grupo->id)->pluck('seccion')->all();

    $this->equipos->asignarSeccion($grupo, null);

    expect($secciones)->toBe(['52', '52'])
        ->and(Inscrito::where('grupo_id', $grupo->id)->pluck('seccion')->all())->toBe([null, null])
        ->and(BitacoraAuditoria::where('accion', 'asignar_seccion')->orderBy('id')->get()
            ->map(fn (BitacoraAuditoria $fila) => [$fila->detalle['antes'], $fila->detalle['despues']])->all())
        ->toBe([['51', '52'], ['52', null]]);
});

test('terminado el periodo, nadie cambia los equipos', function () {
    conInscripcionCerrada();
    $ana = clinicaAprobadaDe('Ana');
    $carla = clinicaAprobadaDe('Carla');
    $grupo = equipoDeTaller('Grupo 1', [$ana, clinicaAprobadaDe('Beto')]);
    $confirmado = equipoDeTaller('Grupo 2', [clinicaAprobadaDe('Dani'), clinicaAprobadaDe('Eli')], GrupoTrabajo::CONFIRMADO);

    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));
    $mensaje = 'El periodo T3-2026 terminó: sus equipos ya no cambian.';

    expect(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->crear($carla)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->salir($ana)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->mover($ana, null)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->confirmar($grupo)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->reabrir($confirmado)))->toBe($mensaje)
        ->and(errorDeValidacion(ConformarEquipos::ERROR, fn () => $this->equipos->repartir(periodoT3(), $this->informatica)))->toBe($mensaje)
        ->and(equipoActualDe($ana))->toBe('Grupo 1');
});

/** Otra persona guarda un equipo con ese nombre justo antes (la fila no pasa por el modelo). */
function otroEquipoConElMismoNombre(GrupoTrabajo $grupo): void
{
    DB::table($grupo->getTable())->insert($grupo->only(['periodo_id', 'carrera_id', 'nombre']) + [
        'estado' => GrupoTrabajo::EN_FORMACION,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

test('si otra persona toma el mismo nombre de equipo a la vez, el equipo se crea con el siguiente', function () {
    enInscripcionAbierta();
    $ana = clinicaAprobadaDe('Ana');
    $choques = 0;
    GrupoTrabajo::creating(function (GrupoTrabajo $grupo) use (&$choques) {
        if ($choques++ === 0) {
            otroEquipoConElMismoNombre($grupo);
        }
    });

    expect($this->equipos->crear($ana)->nombre)->toBe('Grupo 2')
        ->and(equipoActualDe($ana))->toBe('Grupo 2')
        ->and(GrupoTrabajo::orderBy('id')->pluck('nombre')->all())->toBe(['Grupo 1', 'Grupo 2']);
});

test('si el nombre choca tres veces seguidas, no crea el equipo y deja todo como estaba', function () {
    enInscripcionAbierta();
    $ana = clinicaAprobadaDe('Ana');
    GrupoTrabajo::creating(fn (GrupoTrabajo $grupo) => otroEquipoConElMismoNombre($grupo));

    expect(fn () => $this->equipos->crear($ana))->toThrow(UniqueConstraintViolationException::class);

    expect(GrupoTrabajo::count())->toBe(0)
        ->and(equipoActualDe($ana))->toBeNull();
});
