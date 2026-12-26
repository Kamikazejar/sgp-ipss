<?php

use App\Models\AdjuntoObservacion;
use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Observacion;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Notifications\SolicitudRevisada;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(AdjuntoObservacion::DISCO);
    Notification::fake();

    $this->revisor = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
});

function imagen(string $nombre = 'captura.png', int $kilobytes = 200): UploadedFile
{
    return UploadedFile::fake()->create($nombre, $kilobytes, 'image/png');
}

/** Si la ventana (x-modal de Breeze) nace abierta en la página: style="display: block;". */
function ventanaAbierta(string $html, string $nombre): bool
{
    $patron = '/\$event\.detail == \''.preg_quote($nombre, '/').'\' \? show = true.*?style="display: (block|none);"/s';

    expect(preg_match($patron, $html, $coincidencia))->toBe(1, "No se encontró la ventana {$nombre}.");

    return $coincidencia[1] === 'block';
}

/** Pide corrección con los archivos indicados y devuelve la respuesta. */
function pedirCorreccionCon(Solicitud $solicitud, array $adjuntos, string $comentario = '<p>Corrige la ficha.</p>')
{
    return test()->actingAs(test()->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->post(route('staff.practices.request-correction', $solicitud), [
            'comentario' => $comentario,
            'adjuntos' => $adjuntos,
        ]);
}

test('la ventana de corrección permite adjuntar archivos opcionales', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('name="adjuntos[]"', false)
        ->assertSee('Adjuntar archivos')
        ->assertSee('Opcional. PDF, JPG o PNG; hasta 5 archivos de máximo 10 MB cada uno.');
});

test('los archivos adjuntos se guardan con la observación y ambos lados los descargan', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    pedirCorreccionCon($solicitud, [imagen('captura.png', 300), pdf('ejemplo-ficha.pdf', 2048)])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('revision_resultado.titulo', 'Enviado con éxito');

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION);

    $adjuntos = Observacion::sole()->adjuntos;
    expect($adjuntos)->toHaveCount(2)
        ->and($adjuntos[0])
        ->nombre_original->toBe('captura.png')
        ->mime_type->toBe('image/png')
        ->tamano_kb->toBe(300)
        ->hash_sha256->toHaveLength(64)
        ->and($adjuntos[1]->nombre_original)->toBe('ejemplo-ficha.pdf')
        ->and($adjuntos[1]->tamanoLegible())->toBe('2,0 MB');

    foreach ($adjuntos as $adjunto) {
        expect($adjunto->ruta_almacenamiento)->toStartWith("observaciones/{$solicitud->id}/");
        Storage::disk(AdjuntoObservacion::DISCO)->assertExists($adjunto->ruta_almacenamiento);
    }

    expect(BitacoraAuditoria::where('accion', 'cambiar_estado_solicitud')->first()->detalle)
        ->toMatchArray(['adjuntos' => 2]);

    // El revisor ve y descarga los archivos.
    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Archivos adjuntos')
        ->assertSee('captura.png')
        ->assertSee(route('staff.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjuntos[0]->id]));

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjuntos[0]->id]))
        ->assertOk()
        ->assertDownload('captura.png')
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // El estudiante también, desde su solicitud.
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($estudiante)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('ejemplo-ficha.pdf')
        ->assertSee(route('student.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjuntos[1]->id]));

    $this->actingAs($estudiante)
        ->get(route('student.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjuntos[1]->id]))
        ->assertOk()
        ->assertDownload('ejemplo-ficha.pdf');
});

test('el aviso al estudiante dice cuántos archivos se adjuntaron, sin enviarlos por correo', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    pedirCorreccionCon($solicitud, [imagen(), imagen('otra.png'), pdf()]);

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => $aviso->adjuntos === 3);

    expect(Notificacion::where('canal', Notificacion::CANAL_CORREO)->sole()->mensaje)
        ->toContain('El mensaje incluye 3 archivos adjuntos, que puedes descargar desde la plataforma.');
});

test('sin archivos la corrección funciona igual y el aviso no los menciona', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    pedirCorreccionCon($solicitud, [])->assertSessionHasNoErrors();

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION)
        ->and(AdjuntoObservacion::count())->toBe(0)
        ->and(Notificacion::where('canal', Notificacion::CANAL_CORREO)->sole()->mensaje)->not->toContain('archivo');
});

test('se rechazan archivos que no son PDF, JPG o PNG, o que pesan más de 10 MB', function (UploadedFile $archivo, string $mensaje) {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    pedirCorreccionCon($solicitud, [imagen(), $archivo])
        ->assertSessionHasErrors(['adjuntos.1' => $mensaje]);

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Observacion::count())->toBe(0)
        ->and(Storage::disk(AdjuntoObservacion::DISCO)->allFiles())->toBe([]);

    Notification::assertNothingSent();
})->with([
    'Word' => [fn () => UploadedFile::fake()->create('informe.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), 'El archivo «informe.docx» debe ser PDF, JPG o PNG.'],
    'ejecutable' => [fn () => UploadedFile::fake()->create('programa.exe', 50, 'application/x-msdownload'), 'El archivo «programa.exe» debe ser PDF, JPG o PNG.'],
    'disfrazado de imagen' => [fn () => UploadedFile::fake()->create('foto.png', 50, 'application/x-msdownload'), 'El archivo «foto.png» debe ser PDF, JPG o PNG.'],
    'muy pesado' => [fn () => pdf('escaneo.pdf', 10241), 'El archivo «escaneo.pdf» pesa más de 10 MB.'],
]);

test('se aceptan hasta 5 archivos', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    pedirCorreccionCon($solicitud, array_map(fn ($i) => imagen("captura-{$i}.png"), range(1, 6)))
        ->assertSessionHasErrors(['adjuntos' => 'Puedes adjuntar hasta 5 archivos.']);

    expect(Observacion::count())->toBe(0);
});

test('si hay errores, la ventana se vuelve a abrir y pide adjuntar de nuevo', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->followingRedirects()
        ->post(route('staff.practices.request-correction', $solicitud), [
            'comentario' => '',
            'adjuntos' => [UploadedFile::fake()->create('informe.docx', 50, 'application/msword')],
        ])
        ->assertSee('Escribe el comentario antes de enviarlo.')
        ->assertSee('El archivo «informe.docx» debe ser PDF, JPG o PNG.')
        ->assertSee('Si habías adjuntado archivos, vuelve a adjuntarlos.');
});

test('si el cambio de estado falla, no quedan archivos guardados', function () {
    // Recepcionada: no se puede pedir corrección sin tomarla antes.
    $solicitud = crearSolicitud(crearEstudiante());

    pedirCorreccionCon($solicitud, [imagen(), pdf()])->assertSessionHasErrors('estado');

    expect(AdjuntoObservacion::count())->toBe(0)
        ->and(Storage::disk(AdjuntoObservacion::DISCO)->allFiles())->toBe([]);
});

test('la ventana de rechazo también permite adjuntar archivos, con su propio campo', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('name="adjuntos[]"', false)
        ->assertSee('name="adjuntos_rechazo[]"', false)
        ->assertSee('Explica al estudiante por qué se rechaza la solicitud y adjunta evidencia de ser posible.');
});

test('al rechazar, los archivos se guardan con el motivo y el estudiante los descarga', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.reject', $solicitud), [
            'motivo' => '<p>El contrato no acredita la antigüedad.</p>',
            'adjuntos_rechazo' => [pdf('reglamento.pdf')],
        ])
        ->assertSessionHasNoErrors();

    $observacion = Observacion::sole();
    expect(estadoDe($solicitud))->toBe(Estado::RECHAZADA)
        ->and($observacion->tipo)->toBe(Observacion::TIPO_MOTIVO_RECHAZO)
        ->and($observacion->adjuntos)->toHaveCount(1)
        ->and(Notificacion::where('canal', Notificacion::CANAL_CORREO)->sole()->mensaje)
        ->toContain('El mensaje incluye 1 archivo adjunto, que puedes descargar desde la plataforma.');

    $adjunto = $observacion->adjuntos->first();
    Storage::disk(AdjuntoObservacion::DISCO)->assertExists($adjunto->ruta_almacenamiento);

    $this->actingAs($solicitud->estudiante->usuario)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('Motivo del rechazo')
        ->assertSee('reglamento.pdf');

    $this->actingAs($solicitud->estudiante->usuario)
        ->get(route('student.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjunto->id]))
        ->assertOk()
        ->assertDownload('reglamento.pdf');
});

test('si el rechazo tiene errores, se vuelve a abrir su ventana y no la de corrección', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $respuesta = $this->actingAs($this->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->followingRedirects()
        ->post(route('staff.practices.reject', $solicitud), [
            'motivo' => '<p>No cumple.</p>',
            'adjuntos_rechazo' => [UploadedFile::fake()->create('informe.docx', 50, 'application/msword')],
        ])
        ->assertSee('El archivo «informe.docx» debe ser PDF, JPG o PNG.')
        ->assertSee('Si habías adjuntado archivos, vuelve a adjuntarlos.');

    // x-modal de Breeze: la ventana con errores nace abierta (show: true); las demás, cerradas.
    $html = $respuesta->getContent();
    expect(ventanaAbierta($html, 'rechazar-solicitud'))->toBeTrue()
        ->and(ventanaAbierta($html, 'solicitar-correccion'))->toBeFalse()
        ->and(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Storage::disk(AdjuntoObservacion::DISCO)->allFiles())->toBe([]);
});

test('los archivos del campo de la otra ventana no se guardan', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    // Rechazo con archivos en el campo de la corrección: se ignoran.
    $this->actingAs($this->revisor)
        ->post(route('staff.practices.reject', $solicitud), ['motivo' => 'No cumple.', 'adjuntos' => [imagen()]]);

    expect(estadoDe($solicitud))->toBe(Estado::RECHAZADA)
        ->and(AdjuntoObservacion::count())->toBe(0)
        ->and(Storage::disk(AdjuntoObservacion::DISCO)->allFiles())->toBe([]);
});

test('un adjunto solo se descarga desde su propia solicitud y por quien puede verla', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    pedirCorreccionCon($solicitud, [imagen()]);
    $adjunto = AdjuntoObservacion::sole();

    // Otra solicitud del mismo revisor: el adjunto no le pertenece.
    $otra = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $this->actingAs($this->revisor)
        ->get(route('staff.practices.attachments.download', ['solicitud' => $otra->id, 'adjunto' => $adjunto->id]))
        ->assertNotFound();

    // Otro estudiante, ni con su propia solicitud ni con la ajena.
    $this->actingAs($otra->estudiante->usuario)
        ->get(route('student.practices.attachments.download', ['solicitud' => $otra->id, 'adjunto' => $adjunto->id]))
        ->assertNotFound();

    $this->actingAs($otra->estudiante->usuario)
        ->get(route('student.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjunto->id]))
        ->assertNotFound();

    // Un director de otra carrera.
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Técnico en Logística'))
        ->get(route('staff.practices.attachments.download', ['solicitud' => $solicitud->id, 'adjunto' => $adjunto->id]))
        ->assertNotFound();
});
