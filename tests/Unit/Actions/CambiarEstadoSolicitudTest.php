<?php

use App\Actions\CambiarEstadoSolicitud;
use App\Models\AdjuntoObservacion;
use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Observacion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\SeguroEscolar;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\SolicitudRevisada;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| Cambios de estado del revisor (app/Actions/CambiarEstadoSolicitud; RF_08 a RF_10, RF_12,
| RNF_03): qué ofrece cada estado, qué guarda cada cambio y qué pasa si algo falla.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));

    $this->cambiar = app(CambiarEstadoSolicitud::class);
    $this->revisor = coordinadorDe('Ingeniería en Informática');
});

/** Un funcionario de Informática con un rol que solo tiene esas casillas. */
function revisorConCasillas(string ...$permisos): Usuario
{
    $rol = Rol::create(['nombre' => 'rol_de_prueba_'.count($permisos), 'descripcion' => 'Rol de prueba']);
    $rol->permisos()->attach(Permiso::whereIn('nombre', $permisos)->pluck('id'));

    $usuario = funcionarioDe(Rol::COORDINADOR, 'Ingeniería en Informática');
    $usuario->roles()->sync([$rol->id]);

    return $usuario->fresh();
}

function detalleDelCambio(Solicitud $solicitud): array
{
    return BitacoraAuditoria::where('accion', 'cambiar_estado_solicitud')->where('registro_id', $solicitud->id)->sole()->detalle;
}

test('ofrece solo los cambios que permite el estado actual', function (string $estado, array $acciones) {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, $estado);

    expect(CambiarEstadoSolicitud::disponibles($solicitud, $this->revisor))->toBe($acciones);
})->with([
    'Recepcionado' => [Estado::RECEPCIONADO, [CambiarEstadoSolicitud::TOMAR]],
    'En revisión' => [Estado::EN_REVISION, [CambiarEstadoSolicitud::CORREGIR, CambiarEstadoSolicitud::APROBAR, CambiarEstadoSolicitud::RECHAZAR]],
    'Pendiente de estudiante' => [Estado::REQUIERE_CORRECCION, [CambiarEstadoSolicitud::RECHAZAR]],
    'Aprobada' => [Estado::APROBADA, []],
    'Rechazada' => [Estado::RECHAZADA, []],
]);

test('ofrece solo los cambios de las casillas del rol', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    expect(CambiarEstadoSolicitud::disponibles($solicitud, revisorConCasillas(Permiso::SOLICITUDES_VER, Permiso::SOLICITUDES_REVISAR)))
        ->toBe([CambiarEstadoSolicitud::CORREGIR])
        ->and(CambiarEstadoSolicitud::disponibles($solicitud, revisorConCasillas(Permiso::SOLICITUDES_VER)))->toBe([]);
});

test('tomar una solicitud la pasa a «En revisión», con historial, bitácora y aviso al estudiante', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    $correoEnviado = ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::TOMAR);
    $ultimo = $solicitud->ultimoHistorial()->first();

    expect($correoEnviado)->toBeTrue()
        ->and(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and($ultimo->usuario_id)->toEqual($this->revisor->id)
        ->and($ultimo->comentario)->toBeNull()
        ->and(detalleDelCambio($solicitud))->toBe(['folio' => $solicitud->folio, 'antes' => Estado::RECEPCIONADO, 'despues' => Estado::EN_REVISION])
        ->and(Notificacion::where('solicitud_id', $solicitud->id)->orderBy('canal')->pluck('estado_envio', 'canal')->all())
        ->toBe([Notificacion::CANAL_CORREO => Notificacion::ENVIO_ENVIADO, Notificacion::CANAL_PLATAFORMA => Notificacion::ENVIO_ENVIADO]);

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class);
});

test('pedir corrección guarda el comentario y los adjuntos en el disco privado', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $adjuntos = [pdf('formato.pdf', 20), UploadedFile::fake()->create('captura.png', 30, 'image/png')];

    ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::CORREGIR, '<p>Corrige la <strong>ficha</strong>.</p>', $adjuntos);

    $observacion = Observacion::where('solicitud_id', $solicitud->id)->with('adjuntos')->sole();

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION)
        ->and($solicitud->ultimoHistorial()->first()->comentario)->toBe('Se pidieron correcciones al estudiante')
        ->and($observacion->tipo)->toBe(Observacion::TIPO_CORRECCION)
        ->and($observacion->detalle)->toBe('<p>Corrige la <strong>ficha</strong>.</p>')
        ->and($observacion->adjuntos->map->only(['nombre_original', 'mime_type', 'tamano_kb'])->all())->toBe([
            ['nombre_original' => 'formato.pdf', 'mime_type' => 'application/pdf', 'tamano_kb' => 20],
            ['nombre_original' => 'captura.png', 'mime_type' => 'image/png', 'tamano_kb' => 30],
        ])
        ->and(detalleDelCambio($solicitud)['adjuntos'])->toBe(2);

    foreach ($observacion->adjuntos as $adjunto) {
        expect($adjunto->ruta_almacenamiento)->toStartWith('observaciones/'.$solicitud->id.'/')
            ->and($adjunto->hash_sha256)->toHaveLength(64);
        Storage::disk(AdjuntoObservacion::DISCO)->assertExists($adjunto->ruta_almacenamiento);
    }
});

test('rechazar, también mientras se espera al estudiante, deja el motivo en observaciones', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::REQUIERE_CORRECCION);

    ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::RECHAZAR, '<p>No cumple las horas.</p>');

    expect(estadoDe($solicitud))->toBe(Estado::RECHAZADA)
        ->and($solicitud->ultimoHistorial()->first()->comentario)->toBe('Solicitud rechazada (ver motivo)')
        ->and(Observacion::where('solicitud_id', $solicitud->id)->sole()->only(['tipo', 'detalle']))
        ->toBe(['tipo' => Observacion::TIPO_MOTIVO_RECHAZO, 'detalle' => '<p>No cumple las horas.</p>'])
        ->and(detalleDelCambio($solicitud))->toBe(['folio' => $solicitud->folio, 'antes' => Estado::REQUIERE_CORRECCION, 'despues' => Estado::RECHAZADA]);
});

test('aprobar una práctica convencional emite su carta de presentación en el mismo cambio', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);

    ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::APROBAR, areaCarta: 'Informática');

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA)
        ->and(SeguroEscolar::where('solicitud_id', $solicitud->id)->sole()->numero_carta)->toBe('001/2026');
});

test('aprobar la Clínica no emite carta, y los adjuntos solo se guardan al corregir o rechazar', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::APROBAR, null, [pdf('no-va.pdf')]);

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA)
        ->and(SeguroEscolar::count())->toBe(0)
        ->and(Observacion::count())->toBe(0)
        ->and(Storage::disk(Documento::DISCO)->allFiles())->toBe([])
        ->and(detalleDelCambio($solicitud))->not->toHaveKey('adjuntos');
});

test('sin la casilla del cambio, no lo hace', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    expect(fn () => ($this->cambiar)($solicitud, revisorConCasillas(Permiso::SOLICITUDES_VER), CambiarEstadoSolicitud::TOMAR))
        ->toThrow(AuthorizationException::class, 'No tienes permiso para realizar este cambio de estado.');

    expect(estadoDe($solicitud))->toBe(Estado::RECEPCIONADO);
});

test('si la solicitud cambió de estado mientras se revisaba, no aplica nada', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    expect(errorDeValidacion('estado', fn () => ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::APROBAR)))
        ->toBe('La solicitud cambió de estado mientras la revisabas (ahora está «Recepcionado»). Revisa el estado actual antes de continuar.')
        ->and($solicitud->historial()->count())->toBe(1)
        ->and(BitacoraAuditoria::count())->toBe(0);

    Notification::assertNothingSent();
});

test('una solicitud sin historial no tiene cambios disponibles', function () {
    $solicitud = Solicitud::create([
        'estudiante_id' => crearEstudiante()->id,
        'periodo_id' => periodoT3()->id,
        'modalidad_id' => Modalidad::where('codigo', Modalidad::CLINICA)->value('id'),
        'fecha_inicio_practica' => '2026-10-05',
        'fecha_termino_practica' => '2026-12-20',
    ]);

    expect(CambiarEstadoSolicitud::disponibles($solicitud, $this->revisor))->toBe([])
        ->and(errorDeValidacion('estado', fn () => ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::TOMAR)))
        ->toContain('(ahora está «sin estado»)');
});

test('si algo falla después de guardar un adjunto, se borra el archivo y no queda el cambio', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    AdjuntoObservacion::creating(fn () => throw new RuntimeException('Falla al registrar el adjunto'));

    expect(fn () => ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::CORREGIR, '<p>Corrige.</p>', [pdf()]))
        ->toThrow(RuntimeException::class, 'Falla al registrar el adjunto');

    expect(Storage::disk(Documento::DISCO)->allFiles())->toBe([])
        ->and(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Observacion::count())->toBe(0);
});

test('si el disco no guarda un adjunto, borra los que ya guardó y no aplica el cambio', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $primero = "observaciones/{$solicitud->id}/primero.pdf";
    $disco = Mockery::mock();
    $disco->shouldReceive('putFile')->twice()->andReturn($primero, false);
    $disco->shouldReceive('delete')->once()->with([$primero]);
    Storage::shouldReceive('disk')->with(AdjuntoObservacion::DISCO)->andReturn($disco);

    expect(errorDeValidacion('adjuntos', fn () => ($this->cambiar)($solicitud, $this->revisor, CambiarEstadoSolicitud::CORREGIR, '<p>Corrige.</p>', [pdf('uno.pdf'), pdf('dos.pdf')])))
        ->toBe('No fue posible guardar los archivos adjuntos. Inténtalo de nuevo.')
        ->and(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Observacion::count())->toBe(0)
        ->and(AdjuntoObservacion::count())->toBe(0);
});
