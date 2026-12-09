<?php

use App\Models\Comuna;
use App\Models\Documento;
use App\Models\GrupoTrabajo;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\DemoEquiposSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/*
| Datos demo de los equipos de la Clínica (DemoEquiposSeeder). Hoy: 08-12-2026, con la
| inscripción del T3-2026 cerrada y la del T1-2027 abierta.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    Comuna::factory()->create(['nombre' => 'Santiago']);
    Usuario::factory()->create(['email' => 'coordinacion.prueba@ipss.cl', 'password' => 'clave-de-la-demo']);
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));
    app()->detectEnvironment(fn () => 'local');
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->artisan('db:seed', ['--class' => DemoEquiposSeeder::class])->assertSuccessful();
});

function equiposDe(int $anio, int $trimestre): array
{
    $periodo = PeriodoAcademico::where(['anio' => $anio, 'trimestre' => $trimestre])->sole();

    return GrupoTrabajo::where('periodo_id', $periodo->id)->enOrden()->withCount('integrantes')->get()
        ->mapWithKeys(fn (GrupoTrabajo $grupo) => [$grupo->nombre => [$grupo->estado, $grupo->integrantes_count]])
        ->all();
}

test('trae los equipos del T3-2026 (inscripción cerrada) y del T1-2027 (abierta), y los estudiantes entran con la clave de la demo', function () {
    expect(equiposDe(2026, 3))->toBe([
        'Grupo 1' => [GrupoTrabajo::CONFIRMADO, 4],
        'Grupo 2' => [GrupoTrabajo::EN_FORMACION, 1],
        'Grupo 3' => [GrupoTrabajo::EN_FORMACION, 2],
    ])
        ->and(equiposDe(2027, 1))->toBe(['Grupo 1' => [GrupoTrabajo::EN_FORMACION, 1]])
        ->and(GrupoTrabajo::where('nombre', 'Grupo 1')->where('estado', GrupoTrabajo::CONFIRMADO)->sole()->seccionComun())->toBe('51')
        ->and(Usuario::where('email', 'like', 'equipo.%')->count())->toBe(18)
        ->and(Hash::check('clave-de-la-demo', Usuario::where('email', 'equipo.13@estudiante.ipss.cl')->sole()->password))->toBeTrue();

    // Volver a ejecutarlo no duplica nada.
    $this->artisan('db:seed', ['--class' => DemoEquiposSeeder::class])->assertSuccessful();
    expect(Usuario::where('email', 'like', 'equipo.%')->count())->toBe(18);
});

test('en el T3-2026 Coordinación reparte a los cuatro sin equipo', function () {
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $t3 = PeriodoAcademico::where(['anio' => 2026, 'trimestre' => 3])->sole();

    $this->actingAs($coordinador)->get(route('staff.teams.index', ['periodo' => $t3->id]))
        ->assertSee('4</strong> estudiantes sin equipo', false)
        ->assertSee('Repartir automáticamente</button>', false);

    $this->actingAs($coordinador)->post(route('staff.teams.distribute'), ['periodo' => $t3->id, 'carrera' => $coordinador->carrerasACargo()->value('carreras.id')])
        ->assertSessionHas('equipos_resultado', 'Se ubicó a 4 estudiantes: 2 en equipos que ya existían y 2 en el equipo nuevo Grupo 4. Revisa los equipos y confírmalos.');
});

test('en el T1-2027 el estudiante sin equipo ve el próximo paso destacado y puede unirse al Grupo 1', function () {
    $martin = Usuario::where('email', 'equipo.13@estudiante.ipss.cl')->sole();

    $this->actingAs($martin)->get(route('student.dashboard'))
        ->assertSee('Próximo paso: forma tu equipo del Taller de Integración')
        ->assertSee('hasta el 06/01/2027, cierre de la inscripción');

    $this->actingAs($martin)->get(route('student.team.show'))
        ->assertSeeInOrder(['Equipos con cupo', 'Grupo 1', 'Antonia Reyes Demo', 'Unirme']);

    // Y la que está en revisión, Dirección la puede aprobar.
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get(route('staff.practices.index'))
        ->assertSee('Lucas Morales Demo');
});

test('el informe del T3-2026 reúne la sección 51, con la excepción y la convalidación, y muestra lo pendiente', function () {
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $t3 = PeriodoAcademico::where(['anio' => 2026, 'trimestre' => 3])->sole();

    $this->actingAs($coordinador)->get(route('staff.teams.report', ['periodo' => $t3->id]))
        ->assertSeeInOrder([
            'Grupo 1: 4 integrantes, sobre el máximo de 3.',
            'Sección 51', 'Grupo 1', 'Agustín Pino Demo', 'Individual', 'Ignacio Rivas Demo',
            'Sin sección', 'Grupo 2', 'Tomás Muñoz Demo', 'Individual', 'Javiera Campos Demo',
            'Clínica Tecnológica: sin equipo', 'Benjamín Castro Demo',
        ])
        ->assertDontSee('Catalina Navarro Demo');
});
