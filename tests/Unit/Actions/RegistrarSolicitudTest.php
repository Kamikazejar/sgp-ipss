<?php

use App\Actions\RegistrarSolicitud;
use App\Models\BitacoraAuditoria;
use App\Models\CentroPractica;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\HistorialEstado;
use App\Models\Modalidad;
use App\Models\Solicitud;
use App\Models\Supervisor;
use Illuminate\Support\Facades\Storage;

/*
| Registro de una solicitud de práctica (app/Actions/RegistrarSolicitud; RF_02 a RF_07, RF_11):
| empresa, supervisor, solicitud, documentos e historial en una sola transacción. Los datos
| llegan como los deja StoreSolicitudRequest: ya validados y con los RUT normalizados.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    enInscripcionAbierta();
});

/** Datos validados de una práctica con empresa y supervisor. */
function datosValidados(array $cambios = []): array
{
    return [
        'empresa_rut' => '76123456-0',
        'empresa_razon_social' => 'Empresa Tecnológica SpA',
        'supervisor_nombre' => 'Supervisora de Prueba',
        'supervisor_rut' => '11111111-1',
        'supervisor_telefono' => '+56 9 0000 0001',
        'supervisor_email' => 'supervisora@empresa.cl',
        'cargo' => 'Desarrollador de software',
        'descripcion_funciones' => 'Desarrollo de aplicaciones web.',
        'fecha_inicio_practica' => '2026-10-05',
        'fecha_termino_practica' => '2026-12-18',
        'titulo_intermedio' => false,
        ...$cambios,
    ];
}

function registrarSolicitudDe(Estudiante $estudiante, string $modalidad, array $datos, array $archivos = []): Solicitud
{
    return app(RegistrarSolicitud::class)(
        $estudiante,
        Modalidad::where('codigo', $modalidad)->firstOrFail(),
        periodoT3(),
        $datos,
        $archivos,
    );
}

test('registra una práctica convencional con su empresa, su supervisor, sus documentos y su historial', function () {
    $estudiante = crearEstudiante();

    $solicitud = registrarSolicitudDe($estudiante, Modalidad::CONVENCIONAL, datosValidados(['titulo_intermedio' => true]), [
        'ficha_inscripcion' => pdf('ficha firmada.pdf', 120),
        'cert_antiguedad' => pdf('no-lo-pide.pdf'),
    ]);

    $centro = CentroPractica::sole();
    $supervisor = Supervisor::sole();
    $documento = $solicitud->documentos()->sole();
    $historial = HistorialEstado::where('solicitud_id', $solicitud->id)->sole();

    expect($solicitud->folio)->toBe(sprintf('2026-T3-%05d', $solicitud->id))
        ->and($centro->only(['rut_empresa', 'razon_social', 'activo']))->toBe(['rut_empresa' => '76123456-0', 'razon_social' => 'Empresa Tecnológica SpA', 'activo' => true])
        ->and($supervisor->only(['centro_practica_id', 'rut', 'nombre']))->toEqual(['centro_practica_id' => $centro->id, 'rut' => '11111111-1', 'nombre' => 'Supervisora de Prueba'])
        ->and($solicitud->fresh()->only(['centro_practica_id', 'supervisor_id', 'cargo', 'horas_comprometidas', 'titulo_intermedio', 'contrato_indefinido']))->toEqual([
            'centro_practica_id' => $centro->id,
            'supervisor_id' => $supervisor->id,
            'cargo' => 'Desarrollador de software',
            'horas_comprometidas' => 360,
            'titulo_intermedio' => true,
            'contrato_indefinido' => false,
        ])
        ->and($solicitud->fresh()->fecha_termino_practica->toDateString())->toBe('2026-12-18')
        // Solo se guarda lo que la modalidad pide: la convencional no pide el certificado.
        ->and($documento->only(['nombre_original', 'mime_type', 'tamano_kb', 'subido_por']))
        ->toEqual(['nombre_original' => 'ficha firmada.pdf', 'mime_type' => 'application/pdf', 'tamano_kb' => 120, 'subido_por' => $estudiante->usuario_id])
        ->and($documento->ruta_almacenamiento)->toStartWith('solicitudes/'.$solicitud->id.'/')
        ->and($historial->estado->codigo)->toBe(Estado::RECEPCIONADO)
        ->and($historial->usuario_id)->toEqual($estudiante->usuario_id)
        // Empresa y supervisor nuevos: no hay datos anteriores que anotar.
        ->and(BitacoraAuditoria::count())->toBe(0);

    Storage::disk(Documento::DISCO)->assertExists($documento->ruta_almacenamiento);
});

test('una empresa y un supervisor ya registrados se actualizan, se reactivan y quedan en la bitácora', function () {
    $estudiante = crearEstudiante();
    $centro = CentroPractica::create(['rut_empresa' => '76123456-0', 'razon_social' => 'Comercial Antigua Ltda.', 'activo' => false]);
    $supervisor = Supervisor::create([
        'centro_practica_id' => $centro->id,
        'rut' => '11111111-1',
        'nombre' => 'Supervisora de Prueba',
        'email' => 'supervisora@empresa.cl',
        'telefono' => '+56 9 1111 1111',
        'activo' => false,
    ]);

    $solicitud = registrarSolicitudDe($estudiante, Modalidad::CONVENCIONAL, datosValidados(), ['ficha_inscripcion' => pdf()]);

    $cambios = BitacoraAuditoria::orderBy('id')->get()->keyBy('accion');

    expect(CentroPractica::count())->toBe(1)
        ->and(Supervisor::count())->toBe(1)
        ->and($centro->fresh()->only(['razon_social', 'activo']))->toBe(['razon_social' => 'Empresa Tecnológica SpA', 'activo' => true])
        ->and($supervisor->fresh()->only(['telefono', 'activo']))->toBe(['telefono' => '+56 9 0000 0001', 'activo' => true])
        ->and($cambios->keys()->all())->toBe(['actualizar_centro_practica', 'actualizar_supervisor'])
        ->and($cambios['actualizar_centro_practica']->detalle)->toEqual([
            'antes' => ['razon_social' => 'Comercial Antigua Ltda.', 'activo' => false],
            'despues' => ['razon_social' => 'Empresa Tecnológica SpA', 'activo' => true],
            'solicitud_id' => $solicitud->id,
            'folio' => $solicitud->folio,
        ])
        ->and($cambios['actualizar_supervisor']->detalle['antes'])->toEqual(['telefono' => '+56 9 1111 1111', 'activo' => false])
        ->and($cambios['actualizar_supervisor']->usuario_id)->toEqual($estudiante->usuario_id);
});

test('un supervisor con el mismo RUT en otra empresa es otro registro', function () {
    $otraEmpresa = CentroPractica::create(['rut_empresa' => '77777777-7', 'razon_social' => 'Otra Empresa SpA', 'activo' => true]);
    $anterior = supervisorRegistrado($otraEmpresa);

    $solicitud = registrarSolicitudDe(crearEstudiante(), Modalidad::CONVENCIONAL, datosValidados(), ['ficha_inscripcion' => pdf()]);

    expect(Supervisor::count())->toBe(2)
        ->and($solicitud->supervisor_id)->not->toBe($anterior->id)
        ->and($solicitud->supervisor->centroPractica->rut_empresa)->toBe('76123456-0');
});

test('la Clínica no guarda empresa, cargo ni funciones, y se realiza en las fechas del periodo', function () {
    $solicitud = registrarSolicitudDe(crearEstudiante(), Modalidad::CLINICA, [
        'cargo' => 'No aplica',
        'descripcion_funciones' => 'No aplica',
        'titulo_intermedio' => false,
    ], [
        'ficha_inscripcion' => pdf(),
        'rtm_inicial' => pdf('no-lo-pide.pdf'),
    ])->fresh();

    expect($solicitud->only(['centro_practica_id', 'supervisor_id', 'cargo', 'descripcion_funciones', 'horas_comprometidas']))
        ->toBe(['centro_practica_id' => null, 'supervisor_id' => null, 'cargo' => null, 'descripcion_funciones' => null, 'horas_comprometidas' => null])
        ->and($solicitud->fecha_inicio_practica->toDateString())->toBe('2026-10-05')
        ->and($solicitud->fecha_termino_practica->toDateString())->toBe('2026-12-20')
        ->and($solicitud->documentos()->count())->toBe(1);
});

test('el contrato indefinido solo cuenta en la experiencia laboral; el emprendimiento no lleva supervisor', function () {
    $experiencia = registrarSolicitudDe(crearEstudiante(), Modalidad::EXPERIENCIA, datosValidados(['contrato_indefinido' => true]), [
        'ficha_inscripcion' => pdf(),
        'cert_antiguedad' => pdf(),
        // Un valor que no es un archivo no se guarda.
        'rtm_inicial' => 'no es un archivo',
    ]);

    $emprendimiento = registrarSolicitudDe(crearEstudiante(), Modalidad::EMPRENDIMIENTO, datosValidados(['contrato_indefinido' => true]), [
        'ficha_inscripcion' => pdf(),
    ]);

    expect($experiencia->contrato_indefinido)->toBeTrue()
        ->and($experiencia->documentos()->count())->toBe(2)
        ->and($emprendimiento->contrato_indefinido)->toBeFalse()
        ->and($emprendimiento->centro_practica_id)->not->toBeNull()
        ->and($emprendimiento->supervisor_id)->toBeNull();
});

test('el título intermedio solo se guarda si la carrera lo otorga', function () {
    $tecnico = registrarSolicitudDe(crearEstudiante('Técnico en Logística'), Modalidad::CLINICA, ['titulo_intermedio' => true], ['ficha_inscripcion' => pdf()]);

    expect($tecnico->titulo_intermedio)->toBeFalse();
});

test('no registra otra solicitud si el estudiante tiene una en curso', function () {
    $estudiante = crearEstudiante();
    $enCurso = crearSolicitud($estudiante, Modalidad::CLINICA, Estado::EN_REVISION);

    expect(errorDeValidacion('solicitud', fn () => registrarSolicitudDe($estudiante, Modalidad::CLINICA, ['titulo_intermedio' => false], ['ficha_inscripcion' => pdf()])))
        ->toBe("Tu solicitud N.º {$enCurso->folio} está en curso (estado «En revisión»). No puedes enviar otra inscripción mientras siga en proceso. Si es rechazada, podrás inscribirte de nuevo.")
        ->and(Solicitud::count())->toBe(1)
        ->and(Storage::disk(Documento::DISCO)->allFiles())->toBe([]);
});

test('si algo falla después de guardar un documento, se borran los archivos y no queda la solicitud', function () {
    Documento::creating(fn () => throw new RuntimeException('Falla al registrar el documento'));

    expect(fn () => registrarSolicitudDe(crearEstudiante(), Modalidad::CONVENCIONAL, datosValidados(), ['ficha_inscripcion' => pdf()]))
        ->toThrow(RuntimeException::class, 'Falla al registrar el documento');

    expect(Storage::disk(Documento::DISCO)->allFiles())->toBe([])
        ->and(Solicitud::count())->toBe(0)
        ->and(CentroPractica::count())->toBe(0);
});

test('si el disco no guarda un documento, borra los que ya guardó y no queda la solicitud', function () {
    $estudiante = crearEstudiante();
    $disco = Mockery::mock();
    $disco->shouldReceive('putFile')->twice()->andReturn('solicitudes/1/ficha.pdf', false);
    $disco->shouldReceive('delete')->once()->with(['solicitudes/1/ficha.pdf']);
    Storage::shouldReceive('disk')->with(Documento::DISCO)->andReturn($disco);

    expect(errorDeValidacion('documentos.cert_antiguedad', fn () => registrarSolicitudDe($estudiante, Modalidad::EXPERIENCIA, datosValidados(), [
        'ficha_inscripcion' => pdf(),
        'cert_antiguedad' => pdf(),
    ])))->toBe('No fue posible guardar el documento.')
        ->and(Solicitud::count())->toBe(0)
        ->and(Documento::count())->toBe(0);
});
