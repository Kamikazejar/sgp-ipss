<?php

use App\Actions\ConformarEquipos;
use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;

/*
| Equipos de la Clínica Tecnológica para Coordinación y Dirección (RF_13): casilla
| «equipos.gestionar». Hoy, en estas pruebas: 15-10-2026, con el T3-2026 en curso.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));

    $this->coordinador = coordinadorDe('Ingeniería en Informática');
});

function clinicaAprobada(string $carrera = 'Ingeniería en Informática'): Solicitud
{
    return crearSolicitud(crearEstudiante($carrera), Modalidad::CLINICA, Estado::APROBADA);
}

/** Un equipo en formación con esos integrantes (como si lo hubieran formado los estudiantes). */
function equipoCon(string $nombre, Solicitud ...$integrantes): GrupoTrabajo
{
    $grupo = GrupoTrabajo::create([
        'periodo_id' => $integrantes[0]->periodo_id,
        'carrera_id' => $integrantes[0]->estudiante->carrera_id,
        'nombre' => $nombre,
    ]);

    foreach ($integrantes as $solicitud) {
        Inscrito::create(['solicitud_id' => $solicitud->id, 'grupo_id' => $grupo->id]);
    }

    return $grupo->fresh();
}

function moverA(Usuario $quien, Solicitud $solicitud, string|int|null $destino, bool $excepcion = false): TestResponse
{
    return test()->actingAs($quien)->from(route('staff.teams.index'))->post(route('staff.teams.move', $solicitud), [
        'destino' => $destino,
        ...($excepcion ? ['excepcion' => '1'] : []),
    ]);
}

function grupoDe(Solicitud $solicitud): ?string
{
    return $solicitud->fresh()->inscrito?->grupo?->nombre;
}

test('la casilla viene marcada para Dirección y Coordinación; el estudiante no entra', function () {
    expect(Permiso::where('nombre', Permiso::EQUIPOS_GESTIONAR)->firstOrFail()->roles()->pluck('nombre')->all())
        ->toEqualCanonicalizing([Rol::DIRECTOR, Rol::COORDINADOR]);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))->assertOk();
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get(route('staff.teams.index'))->assertOk();
    $this->actingAs(crearEstudiante()->usuario)->get(route('staff.teams.index'))->assertForbidden();

    $this->actingAs($this->coordinador)->get(route('staff.dashboard'))
        ->assertSee(route('staff.teams.index'), false)
        ->assertSee('› Equipos de la Clínica', false);

    Rol::where('nombre', Rol::COORDINADOR)->firstOrFail()->permisos()
        ->detach(Permiso::where('nombre', Permiso::EQUIPOS_GESTIONAR)->value('id'));

    // Un usuario recién cargado: el anterior guarda en memoria los permisos de su última petición.
    $this->actingAs($this->coordinador->fresh())->get(route('staff.teams.index'))->assertForbidden();
});

test('ve los equipos y los estudiantes sin equipo de su carrera, no los de otra', function () {
    [$ana, $beto, $carla] = [clinicaAprobada(), clinicaAprobada(), clinicaAprobada()];
    equipoCon('Grupo 1', $ana, $beto);
    $deLogistica = clinicaAprobada('Técnico en Logística');
    equipoCon('Grupo 1', $deLogistica, clinicaAprobada('Técnico en Logística'));

    // Ni una convencional ni una Clínica sin aprobar aparecen sin equipo.
    crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::APROBADA);
    $enRevision = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('1 equipo')
        ->assertSee('Ingeniería en Informática, periodo T3-2026')
        ->assertSeeInOrder(['Estudiantes sin equipo', $carla->estudiante->usuario->nombre_completo, 'Asignar',
            'Grupo 1', 'En formación', '2 de 3 integrantes', $ana->estudiante->usuario->nombre_completo, $beto->estudiante->usuario->nombre_completo])
        ->assertDontSee($deLogistica->estudiante->usuario->nombre_completo)
        ->assertDontSee($enRevision->estudiante->usuario->nombre_completo)
        ->assertDontSee('Técnico en Logística');
});

test('no actúa sobre equipos ni estudiantes de otra carrera', function () {
    $deLogistica = clinicaAprobada('Técnico en Logística');
    $grupo = equipoCon('Grupo 1', $deLogistica, clinicaAprobada('Técnico en Logística'));

    $this->actingAs($this->coordinador)->post(route('staff.teams.confirm', $grupo))->assertNotFound();
    $this->actingAs($this->coordinador)->put(route('staff.teams.section', $grupo), ['seccion' => '51'])->assertNotFound();
    moverA($this->coordinador, $deLogistica, null)->assertNotFound();

    // Un estudiante de su carrera tampoco entra a un equipo de otra.
    moverA($this->coordinador, clinicaAprobada(), $grupo->id)->assertSessionHasErrors(['equipo' => 'El Grupo 1 es de otra carrera o de otro periodo.']);

    expect($grupo->fresh()->estado)->toBe(GrupoTrabajo::EN_FORMACION);
});

test('asigna a un estudiante sin equipo, lo mueve entre equipos o lo deja sin equipo', function () {
    [$ana, $beto, $carla] = [clinicaAprobada(), clinicaAprobada(), clinicaAprobada()];
    $grupo1 = equipoCon('Grupo 1', $ana, $beto);
    $nombreCarla = $carla->estudiante->usuario->nombre_completo;

    moverA($this->coordinador, $carla, $grupo1->id)
        ->assertRedirect(route('staff.teams.index', ['periodo' => periodoT3()->id, 'carrera' => $carla->estudiante->carrera_id]))
        ->assertSessionHas('equipos_resultado', "{$nombreCarla} quedó en el Grupo 1.");

    moverA($this->coordinador, $carla, 'nuevo')->assertSessionHas('equipos_resultado', "{$nombreCarla} pasó del Grupo 1 al Grupo 2.");
    moverA($this->coordinador, $carla, 'ninguno')->assertSessionHas('equipos_resultado', "{$nombreCarla} quedó sin equipo (salió del Grupo 2).");

    expect(grupoDe($carla))->toBeNull()
        ->and(GrupoTrabajo::where('nombre', 'Grupo 2')->exists())->toBeFalse()
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->pluck('detalle')->map(fn (array $detalle) => Arr::only($detalle, ['desde', 'hacia']))->all())->toBe([
            ['desde' => null, 'hacia' => 'Grupo 1'],
            ['desde' => 'Grupo 1', 'hacia' => 'Grupo 2'],
            ['desde' => 'Grupo 2', 'hacia' => null],
        ]);

    moverA($this->coordinador, $carla, 'ninguno')->assertSessionHasErrors(['equipo' => 'No está en un equipo.']);
    moverA($this->coordinador, $ana, $grupo1->id)->assertSessionHasErrors(['equipo' => 'Ya está en el Grupo 1.']);
});

test('quien quedó solo, sin equipos con cupo, entra a uno lleno solo con «Excepción», y queda en la bitácora', function () {
    $grupo = equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $cuarto = clinicaAprobada();

    // Solo en este caso aparece la casilla.
    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Grupo 1 (3 de 3, lleno: marca «Excepción»)')
        ->assertSee('<option value="'.$grupo->id.'" x-bind:disabled="! excepcion">', false)
        ->assertSee('name="excepcion"', false);

    moverA($this->coordinador, $cuarto, $grupo->id)
        ->assertSessionHasErrors(['equipo' => 'El Grupo 1 ya tiene 3 integrantes. Si corresponde, marca «Excepción» para sumar uno más.']);

    moverA($this->coordinador, $cuarto, $grupo->id, excepcion: true)->assertSessionHasNoErrors();

    expect($grupo->integrantes()->count())->toBe(4)
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->sole()->detalle['excepcion'])->toBeTrue();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Excepción: 4 integrantes, sobre el máximo de 3.');
});

test('la «Excepción» no corresponde si queda otra salida: ni se ofrece ni se acepta', function (Closure $preparar, string $motivo) {
    $grupo1 = equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $quien = $preparar();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Grupo 1 (3 de 3, lleno)')
        ->assertDontSee('lleno: marca «Excepción»')
        ->assertDontSee('name="excepcion"', false);

    moverA($this->coordinador, $quien, $grupo1->id, excepcion: true)->assertSessionHasErrors(['equipo' => 'El Grupo 1 ya tiene 3 integrantes, el máximo. '
        .str_replace('{nombre}', $quien->estudiante->usuario->nombre_completo, $motivo)
        .' La «Excepción» es solo para quien quedó solo y no tiene ningún equipo con cupo.']);

    expect($grupo1->integrantes()->count())->toBe(3);
})->with([
    'otro equipo tiene cupo' => [function () {
        equipoCon('Grupo 2', clinicaAprobada(), clinicaAprobada());

        return clinicaAprobada();
    }, 'El Grupo 2 todavía tiene cupo.'],
    'un equipo confirmado tiene cupo' => [function () {
        equipoCon('Grupo 2', clinicaAprobada(), clinicaAprobada())->update(['estado' => GrupoTrabajo::CONFIRMADO]);

        return clinicaAprobada();
    }, 'El Grupo 2 todavía tiene cupo: está confirmado, reábrelo para sumar integrantes.'],
    'hay otro estudiante sin equipo' => [function () {
        clinicaAprobada();

        return clinicaAprobada();
    }, 'Hay otro estudiante sin equipo: pueden formar uno entre los dos.'],
    'no está solo en su equipo' => [function () {
        [$ana, $beto] = [clinicaAprobada(), clinicaAprobada()];
        equipoCon('Grupo 2', $ana, $beto, clinicaAprobada());

        return $ana;
    }, '{nombre} está en el Grupo 2, con más integrantes.'],
]);

test('el único integrante de un equipo, sin cupo en otros, entra con «Excepción» a uno lleno y su equipo se borra', function () {
    $grupo1 = equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $carla = clinicaAprobada();
    $grupo2 = equipoCon('Grupo 2', $carla);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Grupo 1 (3 de 3, lleno: marca «Excepción»)');

    moverA($this->coordinador, $carla, $grupo1->id, excepcion: true)->assertSessionHasNoErrors();

    expect(grupoDe($carla))->toBe('Grupo 1')
        ->and($grupo1->integrantes()->count())->toBe(4)
        ->and(GrupoTrabajo::find($grupo2->id))->toBeNull();
});

test('con la «Excepción», un equipo llega como máximo a 4', function () {
    $grupo1 = equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $grupo2 = equipoCon('Grupo 2', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $solo = clinicaAprobada();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Grupo 1 (4 de 3, lleno)')
        ->assertSee('<option value="'.$grupo1->id.'" disabled>', false)
        ->assertSee('Grupo 2 (3 de 3, lleno: marca «Excepción»)');

    moverA($this->coordinador, $solo, $grupo1->id, excepcion: true)
        ->assertSessionHasErrors(['equipo' => 'El Grupo 1 ya tiene 4 integrantes: con la «Excepción», un equipo llega como máximo a 4.']);

    moverA($this->coordinador, $solo, $grupo2->id, excepcion: true)->assertSessionHasNoErrors();

    expect($grupo2->integrantes()->count())->toBe(4);
});

test('confirma un equipo de al menos 2; confirmado no cambia hasta reabrirlo', function () {
    [$ana, $beto, $carla] = [clinicaAprobada(), clinicaAprobada(), clinicaAprobada()];
    $solo = equipoCon('Grupo 2', $carla);
    $grupo = equipoCon('Grupo 1', $ana, $beto);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Le falta 1 integrante para el mínimo de 2: no se puede confirmar.');

    $this->actingAs($this->coordinador)->from(route('staff.teams.index'))->post(route('staff.teams.confirm', $solo))
        ->assertSessionHasErrors(['equipo' => 'El Grupo 2 tiene 1 integrante: un equipo necesita al menos 2.']);

    $this->actingAs($this->coordinador)->post(route('staff.teams.confirm', $grupo))
        ->assertSessionHas('equipos_resultado', 'Grupo 1 confirmado: sus integrantes ya no pueden salir ni sumarse otros.');

    expect($grupo->fresh()->estado)->toBe(GrupoTrabajo::CONFIRMADO);

    moverA($this->coordinador, $ana, 'nuevo')->assertSessionHasErrors(['equipo' => 'El Grupo 1 está confirmado: reábrelo para cambiar sus integrantes.']);
    moverA($this->coordinador, $carla, $grupo->id)->assertSessionHasErrors(['equipo' => 'El Grupo 1 está confirmado: reábrelo para sumar integrantes.']);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSeeInOrder(['Grupo 1', 'Confirmado', 'Reabrir']);

    $this->actingAs($this->coordinador)->post(route('staff.teams.reopen', $grupo))
        ->assertSessionHas('equipos_resultado', 'Grupo 1 reabierto: vuelve a estar en formación.');

    expect($grupo->fresh()->estado)->toBe(GrupoTrabajo::EN_FORMACION)
        ->and(BitacoraAuditoria::whereIn('accion', ['confirmar_equipo', 'reabrir_equipo'])->pluck('accion')->all())
        ->toBe(['confirmar_equipo', 'reabrir_equipo']);
});

test('asigna la sección a todo el equipo y muestra el código de la asignatura', function () {
    [$ana, $beto] = [clinicaAprobada(), clinicaAprobada()];
    $grupo = equipoCon('Grupo 1', $ana, $beto);

    $this->actingAs($this->coordinador)->from(route('staff.teams.index'))->put(route('staff.teams.section', $grupo), ['seccion' => '5-1'])
        ->assertSessionHasErrorsIn('seccion_'.$grupo->id, ['seccion' => 'La sección lleva solo letras y números, por ejemplo 51.']);

    $this->actingAs($this->coordinador)->put(route('staff.teams.section', $grupo), ['seccion' => '51'])
        ->assertSessionHas('equipos_resultado', 'Grupo 1: sección 51 asignada a sus integrantes.');

    expect(Inscrito::pluck('seccion')->all())->toBe(['51', '51'])
        ->and(BitacoraAuditoria::where('accion', 'asignar_seccion')->sole()->detalle)
        ->toMatchArray(['equipo' => 'Grupo 1', 'antes' => null, 'despues' => '51']);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Asignatura: <strong>T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL</strong>', false);

    $this->actingAs($this->coordinador)->put(route('staff.teams.section', $grupo), ['seccion' => ''])
        ->assertSessionHas('equipos_resultado', 'Grupo 1: se quitó la sección.');

    expect(Inscrito::pluck('seccion')->filter()->all())->toBe([]);
});

test('terminado el periodo, los equipos se ven pero ya no cambian', function () {
    [$ana, $beto] = [clinicaAprobada(), clinicaAprobada()];
    $grupo = equipoCon('Grupo 1', $ana, $beto);

    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));

    $this->actingAs($this->coordinador)->get(route('staff.teams.index', ['periodo' => periodoT3()->id]))
        ->assertSee('El periodo T3-2026 terminó: sus equipos ya no cambian. Solo puedes ajustar la sección.')
        ->assertDontSee('Confirmar equipo')
        ->assertDontSee('>Mover<', false);

    $this->actingAs($this->coordinador)->from(route('staff.teams.index'))->post(route('staff.teams.confirm', $grupo))
        ->assertSessionHasErrors(['equipo' => 'El periodo T3-2026 terminó: sus equipos ya no cambian.']);

    $this->actingAs($this->coordinador)->put(route('staff.teams.section', $grupo), ['seccion' => '51'])->assertSessionHasNoErrors();
});

test('el administrador ve los equipos de todas las carreras', function () {
    equipoCon('Grupo 1', clinicaAprobada('Técnico en Logística'), clinicaAprobada('Técnico en Logística'));
    $logistica = GrupoTrabajo::sole()->carrera_id;

    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))->get(route('staff.teams.index', ['carrera' => $logistica]))
        ->assertOk()
        ->assertSee('Técnico en Logística, periodo T3-2026')
        ->assertSee('2 de 3 integrantes');
});

function repartir(Usuario $quien, ?int $carreraId = null): TestResponse
{
    return test()->actingAs($quien)->from(route('staff.teams.index'))->post(route('staff.teams.distribute'), [
        'periodo' => periodoT3()->id,
        'carrera' => $carreraId ?? crearEstudiante()->carrera_id,
    ]);
}

test('antes del cierre de la inscripción no se reparte: los estudiantes todavía forman sus equipos', function () {
    $this->travelTo(now()->setDate(2026, 9, 10)->setTime(10, 0));
    clinicaAprobada();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Los estudiantes pueden formar sus equipos hasta el 25/09/2026, cierre de la inscripción.')
        ->assertDontSee('Repartir automáticamente</button>', false);

    repartir($this->coordinador)->assertSessionHasErrors([
        'equipo' => 'Los estudiantes forman sus equipos hasta el 25/09/2026, cierre de la inscripción: después podrás repartir a quienes sigan sin equipo.',
    ]);

    expect(GrupoTrabajo::count())->toBe(0);
});

test('reparte: completa los equipos que no llegan al mínimo, después los con cupo, y con el resto forma equipos nuevos', function () {
    // Grupo 1 con 1 integrante, Grupo 2 con 2, Grupo 3 confirmado (no se toca) y 6 sin equipo.
    $grupo1 = equipoCon('Grupo 1', clinicaAprobada());
    $grupo2 = equipoCon('Grupo 2', clinicaAprobada(), clinicaAprobada());
    $grupo3 = equipoCon('Grupo 3', clinicaAprobada(), clinicaAprobada());
    $grupo3->update(['estado' => GrupoTrabajo::CONFIRMADO]);
    $grupo2->integrantes()->update(['seccion' => '51']);
    $sinEquipo = collect(range(1, 6))->map(fn () => clinicaAprobada());

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('La inscripción cerró el 25/09/2026: estos estudiantes ya')
        ->assertSee('Repartir automáticamente</button>', false);

    repartir($this->coordinador)
        ->assertSessionHas('equipos_resultado', 'Se ubicó a 6 estudiantes: 3 en equipos que ya existían y 3 en el equipo nuevo Grupo 4. Revisa los equipos y confírmalos.')
        ->assertSessionHas('equipos_avisos', []);

    expect($grupo1->integrantes()->count())->toBe(3)
        ->and($grupo2->integrantes()->count())->toBe(3)
        ->and($grupo3->integrantes()->count())->toBe(2)
        ->and(GrupoTrabajo::where('nombre', 'Grupo 4')->sole()->integrantes()->count())->toBe(3)
        ->and($sinEquipo->every(fn (Solicitud $solicitud) => grupoDe($solicitud) !== null))->toBeTrue()
        // Quien entra a un equipo con sección toma esa sección.
        ->and($grupo2->integrantes()->pluck('seccion')->unique()->all())->toBe(['51'])
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->get()->every(fn ($registro) => $registro->detalle['reparto'] === true && $registro->detalle['desde'] === null))->toBeTrue()
        ->and(BitacoraAuditoria::where('accion', 'mover_integrante')->count())->toBe(6);

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Todos los estudiantes con la Clínica Tecnológica aprobada están en un equipo.')
        ->assertDontSee('Repartir automáticamente</button>', false);
});

test('al repartir nadie queda solo: forma equipos de 2 cuando no calzan de 3', function (int $sinEquipo, array $tamanos) {
    collect(range(1, $sinEquipo))->each(fn () => clinicaAprobada());

    repartir($this->coordinador)->assertSessionHasNoErrors();

    expect(GrupoTrabajo::enOrden()->withCount('integrantes')->pluck('integrantes_count')->all())->toBe($tamanos);
})->with([
    '2' => [2, [2]],
    '4' => [4, [2, 2]],
    '5' => [5, [3, 2]],
    '7' => [7, [3, 2, 2]],
]);

test('si sobra uno y un equipo tiene un cupo, prefiere formar uno nuevo de 2 a dejarlo solo', function () {
    $grupo1 = equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada());
    [$ana, $beto] = [clinicaAprobada(), clinicaAprobada()];

    repartir($this->coordinador)
        ->assertSessionHas('equipos_resultado', 'Se ubicó a 2 estudiantes: 2 en el equipo nuevo Grupo 2. Revisa los equipos y confírmalos.');

    expect($grupo1->integrantes()->count())->toBe(2)
        ->and(grupoDe($ana))->toBe('Grupo 2')
        ->and(grupoDe($beto))->toBe('Grupo 2');
});

test('si queda uno solo y no hay cupo, sigue sin equipo y se avisa', function () {
    equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $solo = clinicaAprobada();

    repartir($this->coordinador)
        ->assertSessionHas('equipos_resultado', 'No se pudo ubicar a nadie.')
        ->assertSessionHas('equipos_avisos', [
            "{$solo->estudiante->usuario->nombre_completo} sigue sin equipo: no quedan equipos con cupo. Súmalo a uno marcando «Excepción».",
        ]);

    expect(grupoDe($solo))->toBeNull();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('sigue sin equipo: no quedan equipos con cupo.');
});

test('si queda uno solo pero un equipo confirmado tiene cupo, el aviso dice que lo reabra (no la «Excepción»)', function () {
    equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    equipoCon('Grupo 2', clinicaAprobada(), clinicaAprobada())->update(['estado' => GrupoTrabajo::CONFIRMADO]);
    $solo = clinicaAprobada();
    $nombre = $solo->estudiante->usuario->nombre_completo;

    repartir($this->coordinador)
        ->assertSessionHas('equipos_resultado', 'No se pudo ubicar a nadie.')
        ->assertSessionHas('equipos_avisos', [
            "{$nombre} sigue sin equipo: los equipos en formación están llenos, pero el Grupo 2, confirmado, tiene cupo. Reábrelo para sumar ahí a {$nombre}.",
        ]);

    expect(grupoDe($solo))->toBeNull();
});

test('solo reparte en las carreras a cargo, y sin nadie sin equipo lo dice', function () {
    $deLogistica = clinicaAprobada('Técnico en Logística');

    repartir($this->coordinador, $deLogistica->estudiante->carrera_id)->assertNotFound();
    expect(grupoDe($deLogistica))->toBeNull();

    repartir($this->coordinador)->assertSessionHas('equipos_resultado', 'No había estudiantes sin equipo que repartir.');
});

test('tamaños de los equipos nuevos', function () {
    expect(array_map(fn (int $cantidad) => ConformarEquipos::tamanosDeEquiposNuevos($cantidad), [0, 1, 2, 3, 4, 5, 6, 7, 8, 10]))->toBe([
        [], [], [2], [3], [2, 2], [3, 2], [3, 3], [3, 2, 2], [3, 3, 2], [3, 3, 2, 2],
    ]);
});

test('en la demostración local se puede repartir aunque la inscripción siga abierta, y se avisa', function () {
    config(['sgp.inscripcion_abierta_demo' => true]);
    app()->detectEnvironment(fn () => 'local');
    $this->withoutMiddleware(PreventRequestForgery::class);
    [$ana, $beto] = [clinicaAprobada(), clinicaAprobada()];

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('Demostración: la inscripción sigue abierta y los estudiantes todavía pueden unirse solos')
        ->assertSee('Repartir automáticamente</button>', false);

    repartir($this->coordinador)->assertSessionHas('equipos_resultado', 'Se ubicó a 2 estudiantes: 2 en el equipo nuevo Grupo 1. Revisa los equipos y confírmalos.');

    expect(grupoDe($ana))->toBe('Grupo 1')->and(grupoDe($beto))->toBe('Grupo 1');
});

test('para asignar o mover hay que elegir el destino; un equipo lleno no se elige si hay otro con cupo', function () {
    $grupo1 = equipoCon('Grupo 1', clinicaAprobada(), clinicaAprobada(), clinicaAprobada());
    $grupo2 = equipoCon('Grupo 2', clinicaAprobada(), clinicaAprobada());
    $carla = clinicaAprobada();

    $this->actingAs($this->coordinador)->get(route('staff.teams.index'))
        ->assertSee('<option value="" disabled selected>Elige el destino…</option>', false)
        ->assertSee('Grupo 1 (3 de 3, lleno)')
        ->assertSee('<option value="'.$grupo1->id.'" disabled>', false)
        ->assertDontSee('name="excepcion"', false)
        ->assertSee('<option value="'.$grupo2->id.'">', false)
        ->assertSee('Cambiar de equipo')
        ->assertSee('<option value="ninguno">Sin equipo</option>', false);

    moverA($this->coordinador, $carla, null)->assertSessionHasErrors(['destino' => 'Elige a qué equipo va el estudiante.']);
    $this->actingAs($this->coordinador)->from(route('staff.teams.index'))->followingRedirects()
        ->post(route('staff.teams.move', $carla), [])
        ->assertSee('<div class="sgp-alerta-error" role="alert">Elige a qué equipo va el estudiante.</div>', false);

    moverA($this->coordinador, $carla, 'otro')->assertSessionHasErrors(['destino' => 'Elige un equipo de la lista.']);

    expect(grupoDe($carla))->toBeNull();
});
