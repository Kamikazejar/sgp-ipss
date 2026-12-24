<?php

use App\Actions\InscribirDeOficio;
use App\Models\Carrera;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\PeriodoAcademico;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\SeguroEscolar;
use App\Models\Solicitud;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use App\Support\ListaTaller;
use Database\Seeders\DatosDePruebaSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/*
| Datos de prueba del equipo (DatosDePruebaSeeder, comando sgp:datos-prueba). Hoy: 09-12-2026,
| la semana para la que está armado el escenario (las fechas no se corren), con el T3-2026 en
| curso (inscripción cerrada) y la inscripción del T1-2027 abierta. Con otras fechas de carga:
| DatosDePruebaFechasTest.
*/

beforeEach(function () {
    Storage::fake(Documento::DISCO);
    $this->seed();
    $this->travelTo(now()->setDate(2026, 12, 9)->setTime(10, 0));
    app()->detectEnvironment(fn () => 'local');

    $this->artisan('db:seed', ['--class' => DatosDePruebaSeeder::class])->assertSuccessful();
});

function cuentaDePrueba(int|string $cuenta): Usuario
{
    return Usuario::where('email', is_int($cuenta) ? DatosDePruebaSeeder::correo($cuenta) : $cuenta)->sole();
}

function solicitudDePrueba(int $numero): Solicitud
{
    return cuentaDePrueba($numero)->estudiante->solicitudes()->with(['ultimoHistorial.estado', 'modalidad', 'periodo'])->latest('id')->firstOrFail();
}

function periodoDePrueba(int $anio, int $trimestre): PeriodoAcademico
{
    return PeriodoAcademico::where(['anio' => $anio, 'trimestre' => $trimestre])->sole();
}

test('crea 8 funcionarios y 56 estudiantes, todos con la contraseña 12345678', function () {
    expect(Usuario::count())->toBe(64)
        ->and(Usuario::whereHas('roles', fn ($rol) => $rol->where('nombre', Rol::ESTUDIANTE))->count())->toBe(56)
        ->and(Usuario::all()->every(fn (Usuario $usuario) => Hash::check('12345678', $usuario->password)))->toBeTrue()
        ->and(Usuario::where('activo', false)->pluck('email')->sort()->values()->all())->toBe(['coordinacion.inactiva@ipss.cl', 'est51@estudiante.ipss.cl']);

    // Casos de la cuenta: sin perfil, ficha básica de la lista del Taller y perfil completo.
    expect(cuentaDePrueba(50)->estudiante)->toBeNull()
        ->and(cuentaDePrueba(40)->estudiante->perfilCompleto())->toBeFalse()
        ->and(cuentaDePrueba(41)->estudiante->perfilCompleto())->toBeTrue()
        ->and(cuentaDePrueba(47)->estudiante->solicitudes()->exists())->toBeFalse();

    // Alcance: la compartida coordina dos carreras; la tutoría (rol personalizado) solo ve solicitudes.
    expect(cuentaDePrueba('coordinacion.compartida@ipss.cl')->carrerasACargo()->count())->toBe(2)
        ->and(Rol::where('nombre', DatosDePruebaSeeder::ROL_TUTORIA)->sole()->permisos()->pluck('nombre')->all())->toBe([Permiso::SOLICITUDES_VER])
        ->and(cuentaDePrueba('administracion.prueba@ipss.cl')->esAdministrador())->toBeTrue();
});

test('cada solicitud queda en el estado de su caso, y las convencionales aprobadas con su carta', function () {
    $estadoTrasElUltimoPaso = ['' => Estado::RECEPCIONADO, 'T' => Estado::EN_REVISION, 'C' => Estado::REQUIERE_CORRECCION,
        'R' => Estado::EN_REVISION, 'A' => Estado::APROBADA, 'X' => Estado::RECHAZADA];

    foreach (DatosDePruebaSeeder::ESTUDIANTES as [$numero, , , , , , $modalidad, $pasos]) {
        if ($modalidad === null) {
            continue;
        }

        $solicitud = solicitudDePrueba($numero);

        expect($solicitud->modalidad->codigo)->toBe($modalidad, "est{$numero}")
            ->and($solicitud->estado_actual->codigo)->toBe($estadoTrasElUltimoPaso[substr($pasos, -1)], "est{$numero}");
    }

    expect(solicitudDePrueba(4)->load('estudiante')->tieneRespuestaPorRevisar())->toBeTrue()
        ->and(solicitudDePrueba(25)->titulo_intermedio)->toBeTrue()
        ->and(Solicitud::count())->toBe(49)
        ->and(SeguroEscolar::orderBy('id')->get()->map(fn ($carta) => [$carta->solicitud->estudiante->usuario->email, $carta->numero_carta])->all())->toBe([
            ['est43@estudiante.ipss.cl', '001/2026'],
            ['est38@estudiante.ipss.cl', '002/2026'],
            ['est05@estudiante.ipss.cl', '003/2026'],
        ]);

    // Los documentos son PDF que se abren.
    $documento = solicitudDePrueba(1)->documentos()->firstOrFail();
    expect(Storage::disk(Documento::DISCO)->get($documento->ruta_almacenamiento))->toStartWith('%PDF-1.4')
        ->and($documento->mime_type)->toBe('application/pdf');
});

test('deja los equipos del Taller, la sección de los individuales y las inscripciones de oficio', function () {
    $equipos = fn (PeriodoAcademico $periodo) => GrupoTrabajo::where('periodo_id', $periodo->id)->enOrden()->withCount('integrantes')->get()
        ->mapWithKeys(fn (GrupoTrabajo $grupo) => [$grupo->nombre => [$grupo->estado, $grupo->integrantes_count]])
        ->all();

    expect($equipos(periodoDePrueba(2026, 3)))->toBe([
        'Grupo 1' => [GrupoTrabajo::CONFIRMADO, 3],
        'Grupo 2' => [GrupoTrabajo::EN_FORMACION, 1],
        'Grupo 3' => [GrupoTrabajo::EN_FORMACION, 2],
    ])
        ->and($equipos(periodoDePrueba(2027, 1)))->toBe([
            'Grupo 1' => [GrupoTrabajo::EN_FORMACION, 1],
            'Grupo 2' => [GrupoTrabajo::EN_FORMACION, 2],
        ])
        ->and(GrupoTrabajo::where('estado', GrupoTrabajo::CONFIRMADO)->sole()->seccionComun())->toBe('51')
        ->and(Inscrito::where('solicitud_id', solicitudDePrueba(37)->id)->value('seccion'))->toBe('51')
        ->and(Solicitud::deOficio()->with('estudiante.usuario')->get()->pluck('estudiante.usuario.email')->sort()->values()->all())
        ->toBe(['est40@estudiante.ipss.cl', 'est41@estudiante.ipss.cl']);
});

test('trae los casos que dependen de una solicitud anterior y el recordatorio del RTM pendiente', function () {
    $t1 = periodoDePrueba(2027, 1);
    $bloqueo = fn (int $numero) => Solicitud::bloqueanteDe(cuentaDePrueba($numero)->estudiante, $t1)?->motivoBloqueo($t1)['titulo'];

    expect($bloqueo(43))->toBe('Tu práctica ya fue aprobada')
        ->and($bloqueo(45))->toBe('Tienes una solicitud abierta de otro periodo')
        ->and($bloqueo(46))->toBeNull()
        ->and($bloqueo(44))->toBeNull()
        ->and(Solicitud::intermedioAprobadoDe(cuentaDePrueba(44)->estudiante))->not->toBeNull()
        ->and(PeriodoAcademico::conInscripcionAbiertaHoy()?->is($t1))->toBeTrue();

    // Las convalidaciones del T3 se aprobaron antes de que empezara el trimestre: sus recordatorios salen en la próxima pasada (también el de la convalidación por emprendimiento, est39).
    expect(solicitudDePrueba(37)->esperaRecordatorioRtm())->toBeTrue();
    $this->artisan('sgp:recordatorios-rtm')->expectsOutput('Se enviaron 2 recordatorios del RTM final.')->assertSuccessful();
});

test('la carta queda lista: configuración completa y plantillas subidas', function () {
    expect(ConfiguracionInstitucional::faltantesParaLaCarta())->toBe([])
        ->and(ConfiguracionInstitucional::valor('firmante_1_nombre'))->toBe('Rodrigo Valenzuela Reyes')
        ->and(ConfiguracionInstitucional::areaDeCarrera(Carrera::where('nombre', DatosDePruebaSeeder::INFORMATICA)->sole()))->toBe('Informática');

    foreach (['ficha_inscripcion', 'rtm_inicial', 'descripcion_del_proceso_y_sus_asignaturas'] as $codigo) {
        $tipo = TipoDocumento::where('codigo', $codigo)->sole();

        expect($tipo->tienePlantilla())->toBeTrue($codigo)
            ->and(Storage::disk(Documento::DISCO)->exists($tipo->plantilla_ruta))->toBeTrue($codigo);
    }

    expect(TipoDocumento::where('codigo', 'ficha_inscripcion')->value('plantilla_nombre'))->toBe('Formulario Solicitud Inscripción - IPSS.docx');
});

test('las pantallas principales abren con los datos de prueba', function () {
    $this->actingAs(cuentaDePrueba('coordinacion.prueba@ipss.cl'));
    $this->get(route('staff.practices.index'))->assertOk()->assertSee('Solicitudes registradas (46)');
    $this->get(route('staff.teams.index', ['periodo' => periodoDePrueba(2026, 3)->id]))->assertOk()->assertSee('Grupo 1');
    $this->get(route('staff.practices.show', solicitudDePrueba(40)))->assertOk()->assertSee('Solicitud creada de oficio');

    // Logística: su coordinación solo ve las de su carrera.
    $this->actingAs(cuentaDePrueba('coordinacion.logistica@ipss.cl'))
        ->get(route('staff.practices.index'))->assertOk()->assertSee('Solicitudes registradas (3)');

    $this->actingAs(cuentaDePrueba(5))->get(route('student.practices.show', solicitudDePrueba(5)))
        ->assertOk()->assertSee('Carta de presentación N.º 003/2026');
});

test('la planilla de ejemplo de la lista del Taller trae inscripciones, una ya inscrita y filas que se omiten', function () {
    $filas = ListaTaller::leer(file_get_contents(base_path(DatosDePruebaSeeder::CARPETA.'/lista-del-taller-ejemplo.csv')));

    $resultado = app(InscribirDeOficio::class)(
        periodoDePrueba(2027, 1),
        Carrera::where('nombre', DatosDePruebaSeeder::INFORMATICA)->sole(),
        cuentaDePrueba('coordinacion.prueba@ipss.cl'),
        $filas,
    );

    expect(collect($resultado['inscritos'])->pluck('cuenta')->all())
        ->toBe([InscribirDeOficio::CUENTA_EXISTENTE, InscribirDeOficio::FICHA_BASICA, InscribirDeOficio::CUENTA_NUEVA, InscribirDeOficio::CUENTA_NUEVA])
        ->and($resultado['conSolicitud'])->toHaveCount(1)
        ->and($resultado['omitidos'])->toHaveCount(5);
});

test('volver a ejecutar el seeder no duplica nada', function () {
    $this->artisan('db:seed', ['--class' => DatosDePruebaSeeder::class])->assertSuccessful();

    expect(Usuario::count())->toBe(64);
});

test('el comando solo funciona en local y no cambia nada si no se confirma', function () {
    $this->artisan('sgp:datos-prueba')
        ->expectsConfirmation('¿Continuar?', 'no')
        ->expectsOutput('No se hizo ningún cambio.')
        ->assertSuccessful();

    expect(Usuario::count())->toBe(64);

    app()->detectEnvironment(fn () => 'production');
    $this->artisan('sgp:datos-prueba', ['--force' => true])->assertFailed();
});
