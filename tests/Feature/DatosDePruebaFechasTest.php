<?php

use App\Actions\CambiarEstadoSolicitud;
use App\Actions\ConformarEquipos;
use App\Models\Carrera;
use App\Models\Documento;
use App\Models\GrupoTrabajo;
use App\Models\HistorialEstado;
use App\Models\Notificacion;
use App\Models\PeriodoAcademico;
use App\Models\SeguroEscolar;
use App\Models\Solicitud;
use App\Models\Usuario;
use Database\Seeders\DatosDePruebaSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
| Fechas de los datos de prueba (DatosDePruebaSeeder): se carguen el día que se carguen, el
| escenario es el del 08-12-2026, corrido en semanas completas. Así la demostración no se
| rompe con el paso de los días (por ejemplo, el día de la defensa).
*/

beforeEach(function () {
    Storage::fake(Documento::DISCO);
    app()->detectEnvironment(fn () => 'local');
});

/** Carga los catálogos y los datos de prueba ese día, a las 10:00. */
function cargarDatosDePruebaEl(string $dia): void
{
    test()->travelTo(Carbon::parse($dia)->setTime(10, 0));
    test()->seed();
    test()->artisan('db:seed', ['--class' => DatosDePruebaSeeder::class])->assertSuccessful();
}

function periodoCargado(int $anio, int $trimestre): PeriodoAcademico
{
    return PeriodoAcademico::where(['anio' => $anio, 'trimestre' => $trimestre])->sole();
}

function solicitudCargada(int $numero): Solicitud
{
    return Usuario::where('email', DatosDePruebaSeeder::correo($numero))->sole()->estudiante->solicitudes()->latest('id')->firstOrFail();
}

test('las fechas se corren en semanas completas desde el 08-12-2026 (también con el cambio de horario)', function () {
    expect(array_map(fn (string $dia) => DatosDePruebaSeeder::desfaseEnDias(Carbon::parse($dia)), [
        '2026-12-08', '2026-12-14', '2026-12-15', '2026-12-24', '2027-01-07', '2027-06-15', '2026-12-07', '2026-12-01',
    ]))->toBe([0, 0, 7, 14, 28, 189, -7, -7]);
});

test('se carguen cuando se carguen: T3 en curso, inscripción del T1 abierta y nada con fecha futura', function (string $dia) {
    cargarDatosDePruebaEl($dia);
    [$t2, $t3, $t1] = [periodoCargado(2026, 2), periodoCargado(2026, 3), periodoCargado(2027, 1)];

    expect($t2->terminado())->toBeTrue()
        ->and($t3->terminado())->toBeFalse()
        ->and($t3->fecha_fin->gte(now()->startOfDay()->addDays(6)))->toBeTrue('el T3 sigue en curso por lo menos seis días más')
        ->and($t3->inscripcionEnFecha())->toBeFalse()
        ->and($t3->permiteRepartirEquipos())->toBeTrue()
        ->and($t1->inscripcionEnFecha())->toBeTrue()
        ->and($t1->equiposAbiertosAEstudiantes())->toBeTrue()
        ->and(PeriodoAcademico::conInscripcionAbiertaHoy()?->is($t1))->toBeTrue()
        // Cada fecha cae en el mismo día de la semana: el T3 empieza un lunes, como el 05-10-2026.
        ->and($t3->fecha_inicio->isMonday())->toBeTrue();

    foreach ([Solicitud::class, HistorialEstado::class, Notificacion::class, SeguroEscolar::class, GrupoTrabajo::class] as $modelo) {
        expect(Carbon::parse($modelo::max('created_at'))->lte(now()))->toBeTrue("{$modelo} con fecha futura");
    }

    // La Clínica aprobada del T1 forma su equipo.
    $this->actingAs(Usuario::where('email', DatosDePruebaSeeder::correo(21))->sole());
    expect(app(ConformarEquipos::class)->crear(solicitudCargada(21))->integrantes()->count())->toBe(1);
})->with(['2026-12-09', '2026-12-24', '2027-01-07', '2027-06-15']);

test('el comando dice hasta cuándo van los periodos', function () {
    $this->travelTo(Carbon::parse('2027-01-07')->setTime(10, 0));
    $this->seed();

    $this->artisan('db:seed', ['--class' => DatosDePruebaSeeder::class])
        ->expectsOutputToContain('Periodos: T2-2026 terminado; T3-2026 en curso hasta el 17-01-2027 (inscripción cerrada); T1-2027 con la inscripción abierta hasta el 03-02-2027.')
        ->assertSuccessful();
});

test('el caso de la «Excepción» del T3: repartir llena los equipos y la estudiante aprobada después entra como 4.ª integrante', function () {
    cargarDatosDePruebaEl('2027-01-07');
    $t3 = periodoCargado(2026, 3);
    $informatica = Carrera::where('nombre', DatosDePruebaSeeder::INFORMATICA)->sole();
    $coordinacion = Usuario::where('email', 'coordinacion.prueba@ipss.cl')->sole();
    $equipos = app(ConformarEquipos::class);

    // Con seis sin equipo y equipos con cupo, la «Excepción» no aparece.
    $this->actingAs($coordinacion)->get(route('staff.teams.index', ['periodo' => $t3->id, 'carrera' => $informatica->id]))
        ->assertSee('6</strong> estudiantes sin equipo', false)
        ->assertDontSee('name="excepcion"', false);

    expect($equipos->repartir($t3, $informatica->id))->toMatchArray(['existentes' => 3, 'nuevos' => ['Grupo 4' => 3], 'sinUbicar' => []])
        ->and(GrupoTrabajo::de($t3, $informatica->id)->withCount('integrantes')->get()->pluck('integrantes_count')->all())->toBe([3, 3, 3, 3]);

    // est36 estaba en revisión: al aprobarla queda sola, sin equipos con cupo.
    $colomba = solicitudCargada(36);
    app(CambiarEstadoSolicitud::class)($colomba, Usuario::where('email', 'direccion.prueba@ipss.cl')->sole(), CambiarEstadoSolicitud::APROBAR);

    $this->actingAs($coordinacion)->get(route('staff.teams.index', ['periodo' => $t3->id, 'carrera' => $informatica->id]))
        ->assertSee('Grupo 4 (3 de 3, lleno: marca «Excepción»)')
        ->assertSee('name="excepcion"', false);

    $grupo4 = GrupoTrabajo::de($t3, $informatica->id)->where('nombre', 'Grupo 4')->sole();
    $equipos->mover($colomba->fresh(), $grupo4, excepcion: true);

    expect($grupo4->integrantes()->count())->toBe(4);
});
