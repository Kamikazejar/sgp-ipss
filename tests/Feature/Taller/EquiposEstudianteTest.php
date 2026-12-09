<?php

use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\Modalidad;
use App\Models\Solicitud;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Testing\TestResponse;

/*
| «Mi equipo» del Taller de Integración (HU-03 E2; HU-01 E2 y HU-02 E2 para las
| modalidades individuales). Hoy, en estas pruebas: 10-09-2026, con la inscripción del
| T3-2026 abierta (del 12-08 al 25-09; el trimestre va del 05-10 al 20-12).
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 9, 10)->setTime(10, 0));
});

function deClinica(string $carrera = 'Ingeniería en Informática', string $estado = Estado::APROBADA): Solicitud
{
    return crearSolicitud(crearEstudiante($carrera), Modalidad::CLINICA, $estado);
}

function crearEquipo(Solicitud $solicitud): TestResponse
{
    return test()->actingAs($solicitud->estudiante->usuario)->from(route('student.team.show'))->post(route('student.team.store'));
}

function unirseA(Solicitud $solicitud, GrupoTrabajo $grupo): TestResponse
{
    return test()->actingAs($solicitud->estudiante->usuario)->from(route('student.team.show'))->post(route('student.team.join', $grupo));
}

function salirDelEquipo(Solicitud $solicitud): TestResponse
{
    return test()->actingAs($solicitud->estudiante->usuario)->from(route('student.team.show'))->delete(route('student.team.leave'));
}

function equipo(string $nombre): GrupoTrabajo
{
    return GrupoTrabajo::where('nombre', $nombre)->sole();
}

function verMiEquipo(Solicitud $solicitud): TestResponse
{
    return test()->actingAs($solicitud->estudiante->usuario)->get(route('student.team.show'));
}

test('el menú y el panel del estudiante llevan a «Mi equipo»', function () {
    $this->actingAs(crearEstudiante()->usuario)->get(route('student.dashboard'))
        ->assertSee(route('student.team.show'), false)
        ->assertSee('› Mi equipo', false);
});

test('sin una solicitud aprobada todavía no hay equipo', function () {
    $enRevision = deClinica(estado: Estado::EN_REVISION);

    verMiEquipo($enRevision)->assertOk()
        ->assertSee('Cuando tu solicitud de práctica esté aprobada')
        ->assertDontSee('Crear un equipo nuevo');

    crearEquipo($enRevision)->assertSessionHasErrors(['equipo' => 'Tu equipo se forma cuando tu solicitud de la Clínica Tecnológica esté aprobada.']);

    expect(GrupoTrabajo::count())->toBe(0);
});

test('con una modalidad individual cursa el Taller solo y no puede crear ni unirse a equipos', function (string $modalidad, string $nombre) {
    $grupo = GrupoTrabajo::create(['periodo_id' => periodoT3()->id, 'carrera_id' => crearEstudiante()->carrera_id, 'nombre' => 'Grupo 1']);
    $individual = crearSolicitud(crearEstudiante(), $modalidad, Estado::APROBADA);

    verMiEquipo($individual)
        ->assertSee('Taller de Integración: individual')
        ->assertSee("Tu modalidad, «{$nombre}» (periodo T3-2026), cursa el", false)
        ->assertDontSee('Crear un equipo nuevo')
        ->assertDontSee('Unirme');

    crearEquipo($individual)->assertSessionHasErrors(['equipo' => 'Solo los estudiantes con la Clínica Tecnológica aprobada forman equipos.']);
    unirseA($individual, $grupo)->assertSessionHasErrors('equipo');

    expect(Inscrito::count())->toBe(0);
})->with([
    'convencional (HU-01 E2)' => [Modalidad::CONVENCIONAL, 'Taller de Integración + Práctica Convencional'],
    'convalidación (HU-02 E2)' => [Modalidad::EXPERIENCIA, 'Taller de Integración + Convalidación Experiencia Profesional'],
]);

test('el estudiante de la Clínica crea un equipo, que el sistema nombra «Grupo 1», «Grupo 2»…', function () {
    $ana = deClinica();
    $beto = deClinica();

    crearEquipo($ana)
        ->assertRedirect(route('student.team.show'))
        ->assertSessionHas('equipo_resultado', 'Creaste el Grupo 1. Avisa a tus compañeros de carrera para que se unan desde «Mi equipo».');

    crearEquipo($beto);

    $grupo = equipo('Grupo 1');

    expect($grupo->only(['periodo_id', 'carrera_id', 'estado']))->toBe([
        'periodo_id' => periodoT3()->id, 'carrera_id' => $ana->estudiante->carrera_id, 'estado' => GrupoTrabajo::EN_FORMACION,
    ])
        ->and($ana->fresh()->inscrito->grupo_id)->toBe($grupo->id)
        ->and($ana->fresh()->inscrito->seccion)->toBeNull()
        ->and(equipo('Grupo 2')->integrantes()->sole()->solicitud_id)->toBe($beto->id)
        ->and(BitacoraAuditoria::where('accion', 'crear_equipo')->count())->toBe(2);

    verMiEquipo($ana)
        ->assertSeeInOrder(['Grupo 1', 'En formación', $ana->estudiante->usuario->nombre_completo, '(tú)'])
        ->assertSee('Falta al menos 1 integrante: un equipo necesita entre 2 y 3.')
        ->assertSee('Coordinación te asignará la sección del Taller de Integración.')
        ->assertSee('Eres su único integrante: si sales, el Grupo 1 se elimina.');
});

test('se une a un equipo con cupo de su carrera hasta el máximo de 3', function () {
    $integrantes = collect(range(1, 4))->map(fn () => deClinica());
    crearEquipo($integrantes[0]);
    $grupo = equipo('Grupo 1');

    verMiEquipo($integrantes[1])
        ->assertSeeInOrder(['Equipos con cupo', 'Grupo 1', $integrantes[0]->estudiante->usuario->nombre_completo, '2', 'Unirme']);

    unirseA($integrantes[1], $grupo)->assertSessionHas('equipo_resultado', 'Te uniste al Grupo 1.');
    unirseA($integrantes[2], $grupo)->assertSessionHasNoErrors();

    // Lleno: ya no aparece en la lista, y unirse por otra vía se rechaza.
    verMiEquipo($integrantes[3])->assertDontSee('Unirme')->assertSee('Todavía no hay equipos con cupo en tu carrera.');
    unirseA($integrantes[3], $grupo)->assertSessionHasErrors(['equipo' => 'El Grupo 1 ya tiene 3 integrantes, el máximo.']);

    expect($grupo->integrantes()->count())->toBe(3)
        ->and(BitacoraAuditoria::where('accion', 'unirse_equipo')->count())->toBe(2);
});

test('no se une a un equipo de otra carrera, ni crea o se une a otro si ya tiene equipo', function () {
    $ana = deClinica();
    $beto = deClinica();
    crearEquipo($ana);
    crearEquipo($beto);

    $deOtraCarrera = deClinica('Técnico en Logística');

    verMiEquipo($deOtraCarrera)->assertDontSee('Grupo 1')->assertSee('Crear un equipo nuevo');
    unirseA($deOtraCarrera, equipo('Grupo 1'))->assertSessionHasErrors(['equipo' => 'El Grupo 1 es de otra carrera o de otro periodo.']);

    crearEquipo($ana)->assertSessionHasErrors(['equipo' => 'Ya estás en el Grupo 1: sal de ese equipo antes de crear otro.']);
    unirseA($ana, equipo('Grupo 2'))->assertSessionHasErrors(['equipo' => 'Ya estás en el Grupo 1: sal de ese equipo antes de unirte a otro.']);
    unirseA($ana, equipo('Grupo 1'))->assertSessionHasErrors(['equipo' => 'Ya estás en el Grupo 1.']);

    // Cada carrera numera sus equipos desde 1.
    crearEquipo($deOtraCarrera);
    expect(GrupoTrabajo::where('carrera_id', $deOtraCarrera->estudiante->carrera_id)->value('nombre'))->toBe('Grupo 1');
});

test('sale del equipo mientras no esté confirmado; un equipo vacío se borra y su número se reutiliza', function () {
    [$ana, $beto, $carla] = [deClinica(), deClinica(), deClinica()];
    crearEquipo($ana);
    unirseA($beto, equipo('Grupo 1'));
    crearEquipo($carla);

    salirDelEquipo($beto)->assertSessionHas('equipo_resultado', 'Saliste del Grupo 1.');
    expect($beto->fresh()->inscrito->grupo_id)->toBeNull()
        ->and(equipo('Grupo 1')->integrantes()->count())->toBe(1);

    salirDelEquipo($ana);
    expect(GrupoTrabajo::where('nombre', 'Grupo 1')->exists())->toBeFalse();

    crearEquipo($beto)->assertSessionHas('equipo_resultado', fn (string $mensaje) => str_starts_with($mensaje, 'Creaste el Grupo 1.'));

    salirDelEquipo(deClinica())->assertSessionHasErrors(['equipo' => 'No estás en un equipo.']);
    expect(BitacoraAuditoria::where('accion', 'salir_equipo')->count())->toBe(2);
});

test('un equipo confirmado no recibe integrantes y nadie sale de él', function () {
    [$ana, $beto, $carla] = [deClinica(), deClinica(), deClinica()];
    crearEquipo($ana);
    unirseA($beto, equipo('Grupo 1'));
    equipo('Grupo 1')->update(['estado' => GrupoTrabajo::CONFIRMADO]);

    verMiEquipo($ana)
        ->assertSee('Confirmado')
        ->assertSee('Coordinación confirmó el equipo: ya no puedes salir.')
        ->assertDontSee('Salir del equipo');

    salirDelEquipo($ana)->assertSessionHasErrors(['equipo' => 'El Grupo 1 ya fue confirmado: para salir, habla con coordinación.']);

    verMiEquipo($carla)->assertDontSee('Unirme');
    unirseA($carla, equipo('Grupo 1'))->assertSessionHasErrors(['equipo' => 'El Grupo 1 ya fue confirmado por coordinación: no recibe más integrantes.']);
});

test('quien se une a un equipo con sección toma esa sección, y ve el código de la asignatura', function () {
    [$ana, $beto] = [deClinica(), deClinica()];
    crearEquipo($ana);
    $ana->fresh()->inscrito->update(['seccion' => '51']);

    unirseA($beto, equipo('Grupo 1'));

    expect($beto->fresh()->inscrito->seccion)->toBe('51');

    verMiEquipo($beto)->assertSee('Asignatura: <strong>T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL</strong>', false);
});

test('terminado el periodo, el equipo ya no cambia', function () {
    [$ana, $beto] = [deClinica(), deClinica()];
    crearEquipo($ana);
    unirseA($beto, equipo('Grupo 1'));

    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));

    verMiEquipo($ana)
        ->assertSee('El periodo T3-2026 terminó: el equipo ya no cambia.')
        ->assertDontSee('Salir del equipo');

    salirDelEquipo($ana)->assertSessionHasErrors(['equipo' => 'El periodo T3-2026 terminó: sus equipos ya no cambian.']);
    crearEquipo(deClinica())->assertSessionHasErrors(['equipo' => 'El periodo T3-2026 terminó: sus equipos ya no cambian.']);
});

test('cerrada la inscripción, el estudiante ya no crea, se une ni sale de un equipo: lo ubica Coordinación', function () {
    [$ana, $beto, $carla] = [deClinica(), deClinica(), deClinica()];
    crearEquipo($ana);
    unirseA($beto, equipo('Grupo 1'));

    // El 25-09 todavía se puede; desde el 26-09, no.
    $this->travelTo(now()->setDate(2026, 9, 25)->setTime(23, 0));
    verMiEquipo($carla)->assertSee('Unirme')->assertSee('hasta el 25/09/2026, cierre de la inscripción');

    $this->travelTo(now()->setDate(2026, 9, 26)->setTime(8, 0));

    verMiEquipo($carla)
        ->assertSee('La inscripción cerró el 25/09/2026 sin que quedaras en un equipo')
        ->assertSee('Coordinación te ubicará en')
        ->assertDontSee('Crear un equipo nuevo')
        ->assertDontSee('Unirme');

    verMiEquipo($ana)
        ->assertSee('La inscripción cerró el 25/09/2026: ya no puedes salir del equipo.')
        ->assertDontSee('Salir del equipo');

    crearEquipo($carla)->assertSessionHasErrors(['equipo' => 'La inscripción del T3-2026 cerró el 25/09/2026: Coordinación te ubicará en un equipo.']);
    unirseA($carla, equipo('Grupo 1'))->assertSessionHasErrors(['equipo' => 'La inscripción del T3-2026 cerró el 25/09/2026: Coordinación te ubicará en un equipo.']);
    salirDelEquipo($ana)->assertSessionHasErrors(['equipo' => 'La inscripción del T3-2026 cerró el 25/09/2026: para cambiarte de equipo, habla con coordinación.']);

    expect(equipo('Grupo 1')->integrantes()->count())->toBe(2);
});

test('en la demostración local, mientras el periodo activo recibe inscripciones, los equipos siguen abiertos', function () {
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    config(['sgp.inscripcion_abierta_demo' => true]);
    app()->detectEnvironment(fn () => 'local');
    $this->withoutMiddleware(PreventRequestForgery::class);

    $ana = deClinica();

    verMiEquipo($ana)->assertSee('Crear un equipo nuevo')->assertSee('mientras la inscripción esté abierta');
    crearEquipo($ana)->assertSessionHasNoErrors();

    expect(GrupoTrabajo::count())->toBe(1);
});

test('la solicitud aprobada de la Clínica destaca el próximo paso: formar el equipo en «Mi equipo»', function () {
    $ana = deClinica();

    $this->actingAs($ana->estudiante->usuario)->get(route('student.practices.show', $ana))
        ->assertSee('Próximo paso: forma tu equipo del Taller de Integración')
        ->assertSee('hasta el 25/09/2026, cierre de la inscripción. Si no lo haces, Coordinación te', false)
        ->assertSee('href="'.route('student.team.show').'" class="sgp-primary-button">Ir a Mi equipo</a>', false);

    crearEquipo($ana);

    $this->actingAs($ana->estudiante->usuario)->get(route('student.practices.show', $ana))
        ->assertDontSee('Próximo paso')
        ->assertSee('Tu equipo del Taller de Integración')
        ->assertSee('Estás en el <strong>Grupo 1</strong> (En formación, 1 de 3 integrantes).', false);

    // Quien la revisa ve en qué equipo está.
    $this->actingAs(coordinadorDe('Ingeniería en Informática'))->get(route('staff.practices.show', $ana))
        ->assertSee('Está en el <strong>Grupo 1</strong> (En formación, 1 de 3 integrantes).', false)
        ->assertSee(route('staff.teams.index', ['periodo' => periodoT3()->id, 'carrera' => $ana->estudiante->carrera_id]));
});

test('cerrada la inscripción, la solicitud dice que Coordinación lo ubicará; otras modalidades o estados no lo muestran', function () {
    $ana = deClinica();
    $convencional = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::APROBADA);
    $enRevision = deClinica(estado: Estado::EN_REVISION);

    $this->travelTo(now()->setDate(2026, 9, 26)->setTime(8, 0));

    $this->actingAs($ana->estudiante->usuario)->get(route('student.practices.show', $ana))
        ->assertSee('Próximo paso: tu equipo del Taller de Integración')
        ->assertSee('La inscripción cerró el 25/09/2026: Coordinación te ubicará en un');

    $this->actingAs($convencional->estudiante->usuario)->get(route('student.practices.show', $convencional))
        ->assertDontSee('Taller de Integración</h3>', false);
    $this->actingAs($enRevision->estudiante->usuario)->get(route('student.practices.show', $enRevision))
        ->assertDontSee('Taller de Integración</h3>', false);
});

test('el panel del estudiante le recuerda formar su equipo mientras no tenga uno', function () {
    $ana = deClinica();

    $this->actingAs($ana->estudiante->usuario)->get(route('student.dashboard'))
        ->assertSee('Próximo paso: forma tu equipo del Taller de Integración');

    crearEquipo($ana);

    $this->actingAs($ana->estudiante->usuario)->get(route('student.dashboard'))
        ->assertDontSee('Próximo paso');

    // Sin una Clínica aprobada, no aparece.
    $this->actingAs(deClinica(estado: Estado::EN_REVISION)->estudiante->usuario)->get(route('student.dashboard'))
        ->assertDontSee('Próximo paso');
});
