<?php

use App\Models\Carrera;
use App\Models\CentroPractica;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\HistorialEstado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Supervisor;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Database\Seeders\CarreraSeeder;
use Database\Seeders\EstadoSeeder;
use Database\Seeders\ModalidadSeeder;
use Database\Seeders\PeriodoAcademicoSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers de solicitudes de práctica
|--------------------------------------------------------------------------
|
| Se usan en tests/Feature/Solicitudes. Las comunas (del estudiante) se crean
| con factories: no se siembran las 346 en cada prueba.
|
*/

function sembrarCatalogosDeSolicitudes(): void
{
    test()->seed([
        RoleSeeder::class,
        CarreraSeeder::class,
        ModalidadSeeder::class,
        EstadoSeeder::class,
        TipoDocumentoSeeder::class,
        PeriodoAcademicoSeeder::class,
    ]);
}

/** Un día dentro de la ventana de inscripción del T3-2026 real (12-08 al 25-09). */
function enInscripcionAbierta(): void
{
    test()->travelTo(now()->setDate(2026, 9, 1)->setTime(10, 0));
}

function periodoT3(): PeriodoAcademico
{
    return PeriodoAcademico::where(['anio' => 2026, 'trimestre' => 3])->firstOrFail();
}

function usuarioConRol(string $rol): Usuario
{
    $usuario = Usuario::factory()->create();
    $usuario->roles()->attach(Rol::where('nombre', $rol)->firstOrFail()->id);

    return $usuario;
}

function crearEstudiante(string $carrera = 'Ingeniería en Informática'): Estudiante
{
    return Estudiante::factory()->create([
        'usuario_id' => usuarioConRol('estudiante')->id,
        'carrera_id' => Carrera::where('nombre', $carrera)->firstOrFail()->id,
    ]);
}

/** Funcionario (director o coordinador) a cargo de las carreras indicadas (responsables_carrera). */
function funcionarioDe(string $rol, string ...$carreras): Usuario
{
    $funcionario = usuarioConRol($rol);

    foreach ($carreras as $carrera) {
        $funcionario->carrerasACargo()->attach(
            Carrera::where('nombre', $carrera)->firstOrFail()->id,
            ['cargo' => $rol]
        );
    }

    return $funcionario;
}

/** Coordinador a cargo de las carreras indicadas (responsables_carrera). */
function coordinadorDe(string ...$carreras): Usuario
{
    return funcionarioDe(Rol::COORDINADOR, ...$carreras);
}

/**
 * Cambia el interruptor INGRESO_LOCAL y vuelve a cargar las rutas, porque
 * routes/auth.php lo lee al registrarlas (al arrancar la aplicación).
 */
function conIngresoLocal(bool $activo): void
{
    config(['sgp.ingreso_local' => $activo]);

    $router = app('router');
    $router->setRoutes(new RouteCollection);
    $router->middleware('web')->group(base_path('routes/web.php'));

    $router->getRoutes()->refreshNameLookups();
    $router->getRoutes()->refreshActionLookups();
}

function pdf(string $nombre = 'documento.pdf', int $kilobytes = 100): UploadedFile
{
    return UploadedFile::fake()->create($nombre, $kilobytes, 'application/pdf');
}

function datosEmpresa(): array
{
    return [
        'empresa_razon_social' => 'Empresa Tecnológica SpA',
        'empresa_rut' => '76.123.456-0',
    ];
}

function datosSupervisor(): array
{
    return [
        'supervisor_nombre' => 'Supervisora de Prueba',
        'supervisor_rut' => '11.111.111-1',
        'supervisor_telefono' => '+56 9 0000 0001',
        'supervisor_email' => 'supervisora@empresa.cl',
    ];
}

/** Empresa ya registrada en la BD (con los mismos datos que datosEmpresa()). */
function empresaRegistrada(array $atributos = []): CentroPractica
{
    return CentroPractica::create([
        'rut_empresa' => '76123456-0',
        'razon_social' => 'Empresa Tecnológica SpA',
        'activo' => true,
        ...$atributos,
    ]);
}

/** Supervisor ya registrado en la empresa indicada (con los datos de datosSupervisor()). */
function supervisorRegistrado(CentroPractica $centro, array $atributos = []): Supervisor
{
    return Supervisor::create([
        'centro_practica_id' => $centro->id,
        'rut' => '11111111-1',
        'nombre' => 'Supervisora de Prueba',
        'email' => 'supervisora@empresa.cl',
        'telefono' => '+56 9 0000 0001',
        'activo' => true,
        ...$atributos,
    ]);
}

/** Antecedentes de la práctica de las modalidades con horas (todas menos la clínica), con la declaración de horas. */
function datosPractica(): array
{
    return [
        'declara_horas' => '1',
        'cargo' => 'Desarrollador de software',
        'descripcion_funciones' => 'Desarrollo de aplicaciones web y mantenimiento de bases de datos.',
        'fecha_inicio_practica' => '2026-10-05',
        'fecha_termino_practica' => '2026-12-18',
    ];
}

/** Datos válidos para enviar una solicitud de la modalidad indicada. */
function datosSolicitud(string $modalidad): array
{
    return match ($modalidad) {
        Modalidad::CLINICA => [
            'titulo_intermedio' => '0',
            'documentos' => ['ficha_inscripcion' => pdf('ficha.pdf')],
        ],
        Modalidad::CONVENCIONAL => datosEmpresa() + datosSupervisor() + datosPractica() + [
            'titulo_intermedio' => '0',
            'documentos' => ['ficha_inscripcion' => pdf('ficha.pdf')],
        ],
        Modalidad::EXPERIENCIA => datosEmpresa() + datosSupervisor() + datosPractica() + [
            'contrato_indefinido' => '0',
            'titulo_intermedio' => '0',
            'documentos' => [
                'ficha_inscripcion' => pdf('ficha.pdf'),
                'cert_antiguedad' => pdf('antiguedad.pdf'),
                'rtm_inicial' => pdf('rtm.pdf'),
            ],
        ],
        Modalidad::EMPRENDIMIENTO => datosPractica() + [
            'tiene_empresa' => '0',
            'titulo_intermedio' => '0',
            'documentos' => [
                'ficha_inscripcion' => pdf('ficha.pdf'),
                'inicio_actividades_sii' => pdf('sii.pdf'),
                'doc_tributario_ventas' => pdf('boletas.pdf'),
                'rtm_inicial' => pdf('rtm.pdf'),
            ],
        ],
    };
}

/** Código del estado actual de la solicitud, leído de nuevo desde la BD. */
function estadoDe(Solicitud $solicitud): string
{
    return $solicitud->fresh()->estado_actual->codigo;
}

/**
 * Crea una solicitud directamente en la BD (sin pasar por el formulario), con su
 * historial hasta el estado indicado.
 */
function crearSolicitud(
    Estudiante $estudiante,
    string $modalidad = Modalidad::CLINICA,
    string $estado = Estado::RECEPCIONADO,
    ?PeriodoAcademico $periodo = null,
): Solicitud {
    $periodo ??= periodoT3();

    $solicitud = Solicitud::create([
        'estudiante_id' => $estudiante->id,
        'periodo_id' => $periodo->id,
        'modalidad_id' => Modalidad::where('codigo', $modalidad)->firstOrFail()->id,
        'fecha_inicio_practica' => $periodo->fecha_inicio,
        'fecha_termino_practica' => $periodo->fecha_fin,
    ]);

    HistorialEstado::create([
        'solicitud_id' => $solicitud->id,
        'estado_id' => Estado::porCodigo(Estado::RECEPCIONADO)->id,
        'usuario_id' => $estudiante->usuario_id,
    ]);

    if ($estado !== Estado::RECEPCIONADO) {
        HistorialEstado::create([
            'solicitud_id' => $solicitud->id,
            'estado_id' => Estado::porCodigo($estado)->id,
            'usuario_id' => usuarioConRol('coordinador')->id,
        ]);
    }

    return $solicitud;
}

/** Adjunta un PDF a la solicitud, guardado en el disco falso de las pruebas. */
function adjuntarDocumento(Solicitud $solicitud, string $tipo = 'ficha_inscripcion', string $nombre = 'ficha.pdf'): Documento
{
    $ruta = Storage::disk(Documento::DISCO)->putFile('solicitudes/'.$solicitud->id, pdf($nombre));

    return $solicitud->documentos()->create([
        'tipo_documento_id' => TipoDocumento::where('codigo', $tipo)->firstOrFail()->id,
        'subido_por' => $solicitud->estudiante->usuario_id,
        'nombre_original' => $nombre,
        'ruta_almacenamiento' => $ruta,
        'mime_type' => 'application/pdf',
        'tamano_kb' => 100,
        'hash_sha256' => str_repeat('a', 64),
    ]);
}
