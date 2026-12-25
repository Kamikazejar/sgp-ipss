<?php

use App\Actions\ResponderCorreccion;
use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Observacion;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\CorreccionRespondida;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| Respuesta del estudiante a las correcciones (app/Actions/ResponderCorreccion; RF_09, RF_11):
| documentos que reemplazan a los vigentes, comentario, vuelta a «En revisión» y aviso a
| quien pidió la corrección.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));

    $this->responder = app(ResponderCorreccion::class);
    $this->revisor = coordinadorDe('Ingeniería en Informática');
});

/** Solicitud «Pendiente de estudiante», con su ficha y la corrección que pidió el revisor. */
function pendienteDeCorreccion(Usuario $revisor, string $modalidad = Modalidad::CONVENCIONAL): Solicitud
{
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, Estado::REQUIERE_CORRECCION);
    adjuntarDocumento($solicitud);

    Observacion::create([
        'solicitud_id' => $solicitud->id,
        'usuario_id' => $revisor->id,
        'tipo' => Observacion::TIPO_CORRECCION,
        'detalle' => '<p>Corrige la ficha.</p>',
    ]);

    return $solicitud;
}

test('el documento nuevo reemplaza al vigente y la solicitud vuelve a «En revisión»', function () {
    $solicitud = pendienteDeCorreccion($this->revisor);
    $anterior = $solicitud->documentos()->sole();
    $estudiante = $solicitud->estudiante->usuario;

    ($this->responder)($solicitud, $estudiante, ['ficha_inscripcion' => pdf('ficha corregida.pdf')], '<p>Adjunto la ficha firmada.</p>');

    $vigente = $solicitud->documentos()->vigentes()->sole();
    $historial = $solicitud->ultimoHistorial()->first();

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and($vigente->nombre_original)->toBe('ficha corregida.pdf')
        ->and($vigente->documento_anterior_id)->toEqual($anterior->id)
        ->and($solicitud->documentos()->count())->toBe(2)
        ->and($historial->usuario_id)->toEqual($estudiante->id)
        ->and($historial->comentario)->toBe('Respondió las correcciones: reemplazó Ficha de inscripción, y dejó un comentario')
        ->and(Observacion::where('tipo', Observacion::TIPO_CORRECCION)->sole()->resuelta)->toBeTrue()
        ->and(Observacion::where('tipo', Observacion::TIPO_RESPUESTA)->sole()->detalle)->toBe('<p>Adjunto la ficha firmada.</p>')
        ->and(BitacoraAuditoria::where('accion', 'responder_correccion')->sole()->detalle)->toBe([
            'folio' => $solicitud->folio,
            'antes' => Estado::REQUIERE_CORRECCION,
            'despues' => Estado::EN_REVISION,
            'documentos' => ['ficha_inscripcion'],
            'comentario' => true,
        ]);

    Storage::disk(Documento::DISCO)->assertExists($vigente->ruta_almacenamiento);
});

test('avisa por correo, y no en el panel, a quien pidió la corrección', function () {
    $solicitud = pendienteDeCorreccion($this->revisor);

    ($this->responder)($solicitud, $solicitud->estudiante->usuario, [], '<p>Ya está corregida.</p>');

    Notification::assertSentTo($this->revisor, CorreccionRespondida::class);

    expect(Notificacion::where('usuario_id', $this->revisor->id)->pluck('canal')->all())->toBe([Notificacion::CANAL_CORREO])
        ->and($solicitud->ultimoHistorial()->first()->comentario)->toBe('Respondió las correcciones con un comentario');
});

test('el revisor desactivado o que ya no tiene la carrera no recibe el aviso', function (Closure $quitarAcceso) {
    $solicitud = pendienteDeCorreccion($this->revisor);
    $quitarAcceso($this->revisor);

    ($this->responder)($solicitud, $solicitud->estudiante->usuario, ['ficha_inscripcion' => pdf()], '');

    Notification::assertNothingSent();

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Notificacion::count())->toBe(0);
})->with([
    'desactivado' => [fn (Usuario $revisor) => $revisor->update(['activo' => false])],
    'sin la carrera' => [fn (Usuario $revisor) => $revisor->carrerasACargo()->detach()],
]);

test('reemplaza varios documentos y sube un alternativo que no había subido', function () {
    $solicitud = pendienteDeCorreccion($this->revisor, Modalidad::EXPERIENCIA);

    ($this->responder)($solicitud, $solicitud->estudiante->usuario, [
        'ficha_inscripcion' => pdf('ficha.pdf'),
        'cert_cotizaciones' => pdf('cotizaciones.pdf'),
        'contrato_servicios' => pdf('no-lo-pide.pdf'),
        'rtm_inicial' => 'no es un archivo',
    ], '');

    $nuevo = $solicitud->documentos()->where('nombre_original', 'cotizaciones.pdf')->sole();

    expect($solicitud->ultimoHistorial()->first()->comentario)
        ->toBe('Respondió las correcciones: reemplazó Ficha de inscripción y Certificado de cotizaciones previsionales')
        ->and($nuevo->documento_anterior_id)->toBeNull()
        ->and($solicitud->documentos()->vigentes()->count())->toBe(2)
        ->and(BitacoraAuditoria::where('accion', 'responder_correccion')->sole()->detalle['comentario'])->toBeFalse();
});

test('una respuesta sin documentos ni comentario no se envía', function () {
    $solicitud = pendienteDeCorreccion($this->revisor);

    expect(errorDeValidacion('respuesta', fn () => ($this->responder)($solicitud, $solicitud->estudiante->usuario, ['cert_antiguedad' => pdf()], '')))
        ->toBe(ResponderCorreccion::MENSAJE_VACIA)
        ->and(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION)
        ->and($solicitud->documentos()->count())->toBe(1);
});

test('solo se responde mientras la solicitud espera al estudiante', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    expect(errorDeValidacion('estado', fn () => ($this->responder)($solicitud, $solicitud->estudiante->usuario, [], '<p>Hola</p>')))
        ->toBe('Tu solicitud ya no espera correcciones (ahora está «En revisión»), así que no se envió tu respuesta.')
        ->and(errorDeValidacion('estado', fn () => ResponderCorreccion::exigirPendiente(null)))
        ->toBe('Tu solicitud ya no espera correcciones (ahora está «sin estado»), así que no se envió tu respuesta.');

    ResponderCorreccion::exigirPendiente(Estado::porCodigo(Estado::REQUIERE_CORRECCION));
});

test('si algo falla después de guardar un documento, se borra el archivo y la solicitud sigue esperando', function () {
    $solicitud = pendienteDeCorreccion($this->revisor);
    $antes = Storage::disk(Documento::DISCO)->allFiles();
    Documento::creating(fn () => throw new RuntimeException('Falla al registrar el documento'));

    expect(fn () => ($this->responder)($solicitud, $solicitud->estudiante->usuario, ['ficha_inscripcion' => pdf()], ''))
        ->toThrow(RuntimeException::class, 'Falla al registrar el documento');

    expect(Storage::disk(Documento::DISCO)->allFiles())->toBe($antes)
        ->and(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION);
});

test('si el disco no guarda un documento, borra los que ya guardó y la solicitud sigue esperando', function () {
    $solicitud = pendienteDeCorreccion($this->revisor, Modalidad::EXPERIENCIA);
    $primero = "solicitudes/{$solicitud->id}/nueva-ficha.pdf";
    $disco = Mockery::mock();
    $disco->shouldReceive('putFile')->twice()->andReturn($primero, false);
    $disco->shouldReceive('delete')->once()->with([$primero]);
    Storage::shouldReceive('disk')->with(Documento::DISCO)->andReturn($disco);

    expect(errorDeValidacion('respuesta', fn () => ($this->responder)($solicitud, $solicitud->estudiante->usuario, ['ficha_inscripcion' => pdf(), 'cert_cotizaciones' => pdf()], '')))
        ->toBe('No fue posible guardar los documentos. Inténtalo de nuevo.')
        ->and(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION)
        ->and($solicitud->documentos()->count())->toBe(1);
});
