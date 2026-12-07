<?php

use App\Actions\ResponderCorreccion;
use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Observacion;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\CorreccionRespondida;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
| Respuesta del estudiante a las correcciones: sube los documentos corregidos (cada
| uno reemplaza al anterior) y/o escribe un comentario. La solicitud vuelve sola a
| «En revisión». El correo va solo a quien pidió la corrección; en el panel de gestión
| la respuesta se ve para todos los funcionarios a cargo de la carrera.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    Notification::fake();

    $this->revisor = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
});

/**
 * Solicitud de experiencia laboral (ficha, certificado de antigüedad y RTM) a la que
 * el revisor ya le pidió correcciones por la pantalla real.
 */
function solicitudConCorreccion(Usuario $revisor, string $modalidad = Modalidad::EXPERIENCIA): Solicitud
{
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, Estado::EN_REVISION);

    adjuntarDocumento($solicitud, 'ficha_inscripcion', 'ficha.pdf');

    if ($modalidad === Modalidad::EXPERIENCIA) {
        adjuntarDocumento($solicitud, 'cert_antiguedad', 'antiguedad.pdf');
        adjuntarDocumento($solicitud, 'rtm_inicial', 'rtm.pdf');
    }

    test()->actingAs($revisor)
        ->post(route('staff.practices.request-correction', $solicitud), ['comentario' => '<p>El RTM no está firmado.</p>'])
        ->assertSessionHasNoErrors();

    return $solicitud;
}

function responder(Solicitud $solicitud, array $datos, bool $seguirRedireccion = false): TestResponse
{
    $prueba = test()->actingAs($solicitud->estudiante->usuario)->from(route('student.practices.show', $solicitud));

    if ($seguirRedireccion) {
        $prueba->followingRedirects();
    }

    return $prueba->post(route('student.practices.respond', $solicitud), $datos);
}

test('el formulario de respuesta aparece solo mientras la solicitud espera al estudiante', function () {
    $enRevision = crearSolicitud(crearEstudiante(), Modalidad::EXPERIENCIA, Estado::EN_REVISION);

    $this->actingAs($enRevision->estudiante->usuario)
        ->get(route('student.practices.show', $enRevision))
        ->assertOk()
        ->assertDontSee('Responder a las correcciones');

    $solicitud = solicitudConCorreccion($this->revisor);

    $this->actingAs($solicitud->estudiante->usuario)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('envía tu respuesta', false)
        ->assertSee('Responder a las correcciones')
        ->assertSee(route('student.practices.respond', $solicitud))
        ->assertSeeInOrder(['Ficha de inscripción', 'ficha.pdf', 'Certificado de antigüedad laboral', 'antiguedad.pdf',
            'Certificado de cotizaciones previsionales', 'No lo adjuntaste', 'Registro de Trabajo Mensual', 'rtm.pdf'])
        ->assertSee('name="documentos[rtm_inicial]"', false)
        ->assertSee('Comentario para el revisor (opcional)')
        ->assertSee('Enviar respuesta');

    // En «Mis solicitudes», la acción lleva directo al formulario.
    $this->actingAs($solicitud->estudiante->usuario)
        ->get(route('student.practices.index'))
        ->assertSee(route('student.practices.show', $solicitud).'#responder', false)
        ->assertSee('Responder correcciones');
});

test('el documento corregido reemplaza al anterior y la solicitud vuelve sola a en revisión', function () {
    $solicitud = solicitudConCorreccion($this->revisor);
    $estudiante = $solicitud->estudiante->usuario;
    $rtmAnterior = Documento::where('nombre_original', 'rtm.pdf')->sole();

    responder($solicitud, ['documentos' => ['rtm_inicial' => pdf('rtm-firmado.pdf')]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('student.practices.show', $solicitud))
        ->assertSessionHas('practice_success', 'Respuesta enviada con éxito. Tu solicitud volvió a «En revisión».');

    $solicitud->refresh();
    $nuevo = Documento::where('nombre_original', 'rtm-firmado.pdf')->sole();

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and($solicitud->ultimoHistorial->usuario_id)->toBe($estudiante->id)
        ->and($solicitud->ultimoHistorial->comentario)->toBe('Respondió las correcciones: reemplazó Registro de Trabajo Mensual')
        // El anterior se conserva como versión antigua; vigentes quedan los mismos tres tipos.
        ->and($nuevo->documento_anterior_id)->toBe($rtmAnterior->id)
        ->and($nuevo->subido_por)->toBe($estudiante->id)
        ->and($solicitud->documentos()->count())->toBe(4)
        ->and($solicitud->documentosVigentes->pluck('nombre_original')->all())->toBe(['ficha.pdf', 'antiguedad.pdf', 'rtm-firmado.pdf'])
        ->and(Observacion::where('tipo', Observacion::TIPO_CORRECCION)->sole()->resuelta)->toBeTrue()
        ->and(Observacion::where('tipo', Observacion::TIPO_RESPUESTA)->sole())
        ->usuario_id->toBe($estudiante->id)
        ->detalle->toBe('');

    Storage::disk(Documento::DISCO)->assertExists($nuevo->ruta_almacenamiento);
    Storage::disk(Documento::DISCO)->assertExists($rtmAnterior->ruta_almacenamiento);

    expect(BitacoraAuditoria::where('accion', 'responder_correccion')->sole())
        ->usuario_id->toBe($estudiante->id)
        ->detalle->toMatchArray([
            'antes' => Estado::REQUIERE_CORRECCION,
            'despues' => Estado::EN_REVISION,
            'documentos' => ['rtm_inicial'],
            'comentario' => false,
        ]);

    // El revisor ve solo el documento nuevo, marcado, y otra vez sus tres opciones.
    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('El estudiante respondió las correcciones el')
        ->assertSeeInOrder(['Respuesta del estudiante', 'Sin comentario', 'Correcciones solicitadas', 'Respondida', 'El RTM no está firmado.'])
        ->assertSeeInOrder(['Ficha de inscripción', 'Certificado de antigüedad laboral', 'Registro de Trabajo Mensual', 'rtm-firmado.pdf', 'Corregido'])
        ->assertDontSee('rtm.pdf')
        ->assertSeeInOrder(['Solicitar corrección', 'Aprobar', 'Rechazar']);

    // El estudiante ya no ve el formulario.
    $this->actingAs($estudiante)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('En revisión')
        ->assertDontSee('Responder a las correcciones')
        ->assertDontSee('rtm.pdf');
});

test('el comentario del estudiante se guarda saneado y lo lee el revisor', function () {
    $solicitud = solicitudConCorreccion($this->revisor);

    responder($solicitud, ['comentario' => '<p>Ya lo <b>firmó</b> mi jefe.</p><script>alert(1)</script>'])
        ->assertSessionHasNoErrors();

    expect(Observacion::where('tipo', Observacion::TIPO_RESPUESTA)->sole()->detalle)
        ->toBe('<p>Ya lo <strong>firmó</strong> mi jefe.</p>')
        ->and($solicitud->fresh()->ultimoHistorial->comentario)->toBe('Respondió las correcciones con un comentario')
        ->and(Documento::count())->toBe(3);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Ya lo <strong>firmó</strong> mi jefe.', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

test('con documentos y comentario, el historial dice ambas cosas', function () {
    $solicitud = solicitudConCorreccion($this->revisor);

    responder($solicitud, [
        'documentos' => ['ficha_inscripcion' => pdf('ficha-nueva.pdf'), 'rtm_inicial' => pdf('rtm-nuevo.pdf')],
        'comentario' => '<p>Adjunto ambos.</p>',
    ])->assertSessionHasNoErrors();

    expect($solicitud->fresh()->ultimoHistorial->comentario)
        ->toBe('Respondió las correcciones: reemplazó Ficha de inscripción y Registro de Trabajo Mensual, y dejó un comentario');
});

test('el estudiante puede agregar el documento alternativo que no había subido', function () {
    $solicitud = solicitudConCorreccion($this->revisor);

    responder($solicitud, ['documentos' => ['cert_cotizaciones' => pdf('cotizaciones.pdf')]])
        ->assertSessionHasNoErrors();

    expect(Documento::where('nombre_original', 'cotizaciones.pdf')->sole()->documento_anterior_id)->toBeNull()
        ->and($solicitud->fresh()->documentosVigentes)->toHaveCount(4);
});

test('una respuesta vacía no se acepta', function (array $datos) {
    $solicitud = solicitudConCorreccion($this->revisor);

    responder($solicitud, $datos)
        ->assertRedirect(route('student.practices.show', $solicitud))
        ->assertSessionHasErrors(['respuesta' => ResponderCorreccion::MENSAJE_VACIA]);

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION)
        ->and(Observacion::where('tipo', Observacion::TIPO_RESPUESTA)->count())->toBe(0);

    // El error se ve junto al formulario, que sigue disponible.
    responder($solicitud, $datos, seguirRedireccion: true)
        ->assertSeeInOrder(['Responder a las correcciones', ResponderCorreccion::MENSAJE_VACIA])
        ->assertSee('Si habías elegido documentos, vuelve a elegirlos.');
})->with([
    'nada' => [[]],
    'editor solo con formato' => [['comentario' => '<p><br></p><b> </b>']],
    'documento que la modalidad no pide' => [['documentos' => ['contrato_servicios' => pdf('contrato.pdf')]]],
]);

test('los documentos corregidos tienen las mismas reglas que en la inscripción', function (UploadedFile $archivo, string $mensaje) {
    $solicitud = solicitudConCorreccion($this->revisor);

    responder($solicitud, ['documentos' => ['rtm_inicial' => $archivo], 'comentario' => '<p>Va corregido.</p>'])
        ->assertSessionHasErrors(['documentos.rtm_inicial' => $mensaje]);

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION)
        ->and(Documento::count())->toBe(3)
        ->and(Storage::disk(Documento::DISCO)->allFiles('solicitudes/'.$solicitud->id))->toHaveCount(3);
})->with([
    'no es PDF' => [fn () => UploadedFile::fake()->create('rtm.docx', 100), 'El documento «Registro de Trabajo Mensual» debe ser un archivo PDF.'],
    'pesa más de 10 MB' => [fn () => pdf('rtm.pdf', 10241), 'El documento «Registro de Trabajo Mensual» no puede superar los 10 MB.'],
]);

test('no se puede responder si la solicitud ya no espera correcciones', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::EXPERIENCIA, Estado::EN_REVISION);

    // Aunque el archivo sea inválido, el aviso es que ya no se puede responder.
    responder($solicitud, ['documentos' => ['rtm_inicial' => UploadedFile::fake()->create('rtm.docx', 100)]])
        ->assertRedirect(route('student.practices.show', $solicitud))
        ->assertSessionHasErrors(['estado' => 'Tu solicitud ya no espera correcciones (ahora está «En revisión»), así que no se envió tu respuesta.'])
        ->assertSessionDoesntHaveErrors('documentos.rtm_inicial');

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Documento::count())->toBe(0);

    responder($solicitud, ['comentario' => '<p>Hola</p>'], seguirRedireccion: true)
        ->assertSee('Tu solicitud ya no espera correcciones')
        ->assertDontSee('Responder a las correcciones');
});

test('un estudiante no puede responder la solicitud de otro', function () {
    $solicitud = solicitudConCorreccion($this->revisor);
    $otro = crearEstudiante();

    $this->actingAs($otro->usuario)
        ->post(route('student.practices.respond', $solicitud), ['comentario' => '<p>Hola</p>'])
        ->assertNotFound();

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION);
});

test('un funcionario no puede responder por el estudiante', function () {
    $solicitud = solicitudConCorreccion($this->revisor);

    $this->actingAs($this->revisor)
        ->post(route('student.practices.respond', $solicitud), ['comentario' => '<p>Hola</p>'])
        ->assertForbidden();

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION);
});

test('se puede corregir varias veces: cada versión reemplaza a la anterior', function () {
    $solicitud = solicitudConCorreccion($this->revisor);

    responder($solicitud, ['documentos' => ['rtm_inicial' => pdf('rtm-v2.pdf')]])->assertSessionHasNoErrors();

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.request-correction', $solicitud), ['comentario' => '<p>Falta la fecha.</p>'])
        ->assertSessionHasNoErrors();

    responder($solicitud, ['documentos' => ['rtm_inicial' => pdf('rtm-v3.pdf')]])->assertSessionHasNoErrors();

    $v1 = Documento::where('nombre_original', 'rtm.pdf')->sole();
    $v2 = Documento::where('nombre_original', 'rtm-v2.pdf')->sole();
    $v3 = Documento::where('nombre_original', 'rtm-v3.pdf')->sole();

    expect($v2->documento_anterior_id)->toBe($v1->id)
        ->and($v3->documento_anterior_id)->toBe($v2->id)
        ->and($solicitud->fresh()->documentosVigentes->pluck('nombre_original')->all())->toBe(['ficha.pdf', 'antiguedad.pdf', 'rtm-v3.pdf'])
        ->and(Observacion::where('tipo', Observacion::TIPO_CORRECCION)->where('resuelta', false)->count())->toBe(0)
        ->and(estadoDe($solicitud))->toBe(Estado::EN_REVISION);
});

test('avisa por correo solo a quien pidió la corrección, sin copiar el comentario', function () {
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $solicitud = solicitudConCorreccion($this->revisor);
    $solicitud->estudiante->usuario->update(['nombre' => 'Camila', 'apellido_paterno' => 'Rojas', 'apellido_materno' => 'Soto']);

    responder($solicitud, [
        'documentos' => ['rtm_inicial' => pdf('rtm-firmado.pdf')],
        'comentario' => '<p>Texto privado del estudiante.</p>',
    ])->assertSessionHasNoErrors();

    Notification::assertSentTo($this->revisor, CorreccionRespondida::class, function (CorreccionRespondida $aviso) use ($solicitud) {
        $correo = $aviso->toMail($this->revisor);
        $texto = implode(' ', $correo->introLines);

        return $aviso->solicitud->is($solicitud)
            && $correo->subject === "El estudiante respondió las correcciones de la solicitud N.º {$solicitud->folio} - ".config('app.name')
            && str_contains($texto, "Camila Rojas Soto respondió las correcciones que pediste en la solicitud de práctica N.º {$solicitud->folio}.")
            && str_contains($texto, 'Reemplazó el documento «Registro de Trabajo Mensual».')
            && str_contains($texto, 'También dejó un comentario, que puedes leer en la plataforma.')
            && ! str_contains($texto, 'Texto privado')
            && $correo->actionText === 'Ver la respuesta'
            && $correo->actionUrl === route('staff.practices.show', $solicitud).'#observaciones';
    });

    Notification::assertNotSentTo($coordinador, CorreccionRespondida::class);

    // Solo la fila del correo: al funcionario no se le deja un aviso personal en el panel.
    expect(Notificacion::where('usuario_id', $this->revisor->id)->get()->map->only(['tipo', 'canal', 'estado_envio'])->all())
        ->toBe([['tipo' => 'respuesta_estudiante', 'canal' => 'correo', 'estado_envio' => 'enviado']]);
});

test('no se avisa a quien pidió la corrección si ya no puede ver la solicitud', function (Closure $cambio) {
    $solicitud = solicitudConCorreccion($this->revisor);
    $cambio($this->revisor);

    responder($solicitud, ['comentario' => '<p>Listo.</p>'])->assertSessionHasNoErrors();

    Notification::assertNotSentTo($this->revisor, CorreccionRespondida::class);

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Notificacion::where('tipo', Notificacion::TIPO_RESPUESTA)->count())->toBe(0);
})->with([
    // Con el parámetro tipado Closure, Pest entrega el cierre tal cual (no lo ejecuta).
    'cuenta desactivada' => [fn (Usuario $revisor) => $revisor->update(['activo' => false])],
    'ya no tiene la carrera a cargo' => [fn (Usuario $revisor) => $revisor->carrerasACargo()->detach()],
]);

test('si el correo al revisor falla, la respuesta igual queda guardada', function () {
    $solicitud = solicitudConCorreccion($this->revisor);

    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'no-existe']);

    responder($solicitud, ['comentario' => '<p>Listo.</p>'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('practice_success');

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Notificacion::where('tipo', Notificacion::TIPO_RESPUESTA)->sole()->estado_envio)->toBe('error');
});

test('el panel de gestión muestra las respuestas por revisar a todos los funcionarios a cargo', function () {
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $deOtraCarrera = coordinadorDe('Técnico en Logística');

    $solicitud = solicitudConCorreccion($this->revisor);
    $solicitud->estudiante->usuario->update(['nombre' => 'Camila', 'apellido_paterno' => 'Rojas', 'apellido_materno' => 'Soto']);

    // Tomada por un funcionario (no respondida por el estudiante): no aparece.
    $tomada = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)->get(route('staff.dashboard'))->assertDontSee('Respuestas de estudiantes por revisar');

    responder($solicitud, ['comentario' => '<p>Listo.</p>'])->assertSessionHasNoErrors();

    foreach ([$this->revisor, $coordinador] as $funcionario) {
        $this->actingAs($funcionario)
            ->get(route('staff.dashboard'))
            ->assertSee('Respuestas de estudiantes por revisar (1)')
            ->assertSee("Solicitud N.º {$solicitud->folio} de Camila Rojas Soto")
            ->assertSee(route('staff.practices.show', $solicitud).'#observaciones', false)
            ->assertDontSee($tomada->folio);

        $this->actingAs($funcionario)
            ->get(route('staff.practices.index'))
            ->assertSeeInOrder([$solicitud->folio, 'Respondida por el estudiante']);
    }

    $this->actingAs($deOtraCarrera)->get(route('staff.dashboard'))->assertDontSee('Respuestas de estudiantes por revisar');

    // Cuando alguien la revisa (aquí, el coordinador la aprueba), sale de la lista.
    $this->actingAs($coordinador)->post(route('staff.practices.approve', $solicitud))->assertSessionHasNoErrors();

    $this->actingAs($this->revisor)->get(route('staff.dashboard'))->assertDontSee('Respuestas de estudiantes por revisar');
    $this->actingAs($this->revisor)->get(route('staff.practices.index'))->assertDontSee('Respondida por el estudiante');
});

test('el panel lista hasta diez respuestas y remite a la lista para el resto', function () {
    foreach (range(1, 12) as $i) {
        responder(solicitudConCorreccion($this->revisor, Modalidad::CLINICA), ['comentario' => '<p>Listo.</p>'])
            ->assertSessionHasNoErrors();
    }

    $this->actingAs($this->revisor)
        ->get(route('staff.dashboard'))
        ->assertSee('Respuestas de estudiantes por revisar (12)')
        ->assertSee('Y 2 más:')
        ->assertSee(route('staff.practices.index', ['estado' => Estado::EN_REVISION]), false);
});
