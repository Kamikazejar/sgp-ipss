<?php

use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Observacion;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Notifications\SolicitudRevisada;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    Notification::fake();

    $this->revisor = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
});

function quitarCasilla(string $rol, string $permiso): void
{
    Rol::where('nombre', $rol)->firstOrFail()->permisos()->detach(
        Permiso::where('nombre', $permiso)->firstOrFail()->id
    );
}

test('abrir la solicitud no cambia su estado', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $solicitud))->assertOk();

    expect(estadoDe($solicitud))->toBe(Estado::RECEPCIONADO);
});

test('recepcionada, el menú solo ofrece pasar a en revisión', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Presiona para cambiar estado')
        ->assertSee(route('staff.practices.take', $solicitud))
        ->assertDontSee('Solicitar corrección')
        ->assertDontSee(route('staff.practices.approve', $solicitud));
});

test('en revisión el menú ofrece solicitar corrección, aprobar y rechazar', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertDontSee(route('staff.practices.take', $solicitud))
        ->assertSeeInOrder(['Solicitar corrección', 'Aprobar', 'Rechazar'])
        ->assertSee('Comentario obligatorio')
        ->assertSee('Escribe detalladamente qué se solicita corregir y adjunta evidencia de ser posible.')
        ->assertSee('¿Confirmas la aprobación de esta solicitud?')
        ->assertSee('Motivo del rechazo (obligatorio)');
});

test('el revisor toma la solicitud en revisión y se avisa al estudiante (RF_12)', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.take', $solicitud))
        ->assertRedirect(route('staff.practices.show', $solicitud))
        ->assertSessionHas('practice_success', 'La solicitud quedó «En revisión». Se avisó al estudiante en la plataforma y por correo.');

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and($solicitud->fresh()->ultimoHistorial->usuario_id)->toBe($this->revisor->id)
        ->and(BitacoraAuditoria::where('accion', 'cambiar_estado_solicitud')->first()->detalle)
        ->toMatchArray(['antes' => Estado::RECEPCIONADO, 'despues' => Estado::EN_REVISION]);

    // Como todo cambio de estado, avisa al estudiante en su panel y por correo.
    Notification::assertSentTo($estudiante, SolicitudRevisada::class, function (SolicitudRevisada $aviso) use ($solicitud) {
        return $aviso->tipo === SolicitudRevisada::EN_REVISION && $aviso->solicitud->is($solicitud);
    });

    expect(Notificacion::orderBy('canal')->get()->map->only(['usuario_id', 'tipo', 'canal', 'estado_envio', 'asunto'])->all())
        ->toBe([
            ['usuario_id' => $estudiante->id, 'tipo' => 'cambio_estado', 'canal' => 'correo', 'estado_envio' => 'enviado',
                'asunto' => "Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: En revisión"],
            ['usuario_id' => $estudiante->id, 'tipo' => 'cambio_estado', 'canal' => 'plataforma', 'estado_envio' => 'enviado',
                'asunto' => "Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: En revisión"],
        ]);
});

test('si el correo de «En revisión» falla, el cambio queda y se dice en pantalla', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'no-existe']);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.take', $solicitud))
        ->assertSessionHas('practice_success', 'La solicitud quedó «En revisión». No se pudo enviar el correo al estudiante: verá el aviso en su panel al ingresar.');

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Notificacion::where('canal', 'plataforma')->sole()->leida_en)->toBeNull();
});

test('pedir corrección guarda el comentario saneado, avisa al estudiante y deja la solicitud pendiente de estudiante', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.request-correction', $solicitud), [
            'comentario' => '<p>Falta la <b>firma</b> del supervisor.</p><script>alert(1)</script><img src=x onerror=alert(1)>',
        ])
        ->assertRedirect(route('staff.practices.show', $solicitud))
        ->assertSessionHas('revision_resultado', [
            'titulo' => 'Enviado con éxito',
            'mensaje' => 'La solicitud quedó «Pendiente de estudiante».',
            'avisado' => true,
        ]);

    expect(estadoDe($solicitud))->toBe(Estado::REQUIERE_CORRECCION);

    $observacion = Observacion::sole();
    expect($observacion->tipo)->toBe(Observacion::TIPO_CORRECCION)
        ->and($observacion->usuario_id)->toBe($this->revisor->id)
        ->and($observacion->detalle)->toBe('<p>Falta la <strong>firma</strong> del supervisor.</p>');

    Notification::assertSentTo($estudiante, SolicitudRevisada::class, function (SolicitudRevisada $aviso) use ($solicitud) {
        return $aviso->tipo === SolicitudRevisada::CORRECCION && $aviso->solicitud->is($solicitud);
    });

    // Un aviso en la plataforma y uno por correo, con el mismo texto.
    expect(Notificacion::orderBy('canal')->get()->map->only(['usuario_id', 'tipo', 'canal', 'estado_envio', 'asunto'])->all())
        ->toBe([
            ['usuario_id' => $estudiante->id, 'tipo' => 'observacion', 'canal' => 'correo', 'estado_envio' => 'enviado',
                'asunto' => "Tienes un mensaje de observación sobre tu solicitud N.º {$solicitud->folio}"],
            ['usuario_id' => $estudiante->id, 'tipo' => 'observacion', 'canal' => 'plataforma', 'estado_envio' => 'enviado',
                'asunto' => "Tienes un mensaje de observación sobre tu solicitud N.º {$solicitud->folio}"],
        ]);

    // El revisor ve la ventana de resultado (mensaje de un solo uso) y la observación.
    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Enviado con éxito')
        ->assertSee('Se avisó al estudiante en la plataforma y por correo.')
        ->assertSee('Correcciones solicitadas')
        ->assertSee('Pendiente de estudiante');

    // El estudiante ve la observación en su solicitud.
    $this->actingAs($estudiante)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('Tu solicitud necesita correcciones')
        ->assertSee('Falta la <strong>firma</strong> del supervisor.', false);
});

test('el comentario es obligatorio aunque el editor envíe solo formato', function (string $campo, string $ruta, ?string $valor) {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->post(route($ruta, $solicitud), [$campo => $valor])
        ->assertSessionHasErrors([$campo => 'Escribe el comentario antes de enviarlo.']);

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Observacion::count())->toBe(0);

    Notification::assertNothingSent();
})->with([
    'corrección vacía' => ['comentario', 'staff.practices.request-correction', null],
    'corrección con solo formato' => ['comentario', 'staff.practices.request-correction', '<p><br></p><p>&nbsp;</p>'],
    'rechazo vacío' => ['motivo', 'staff.practices.reject', ''],
    'rechazo con solo etiquetas' => ['motivo', 'staff.practices.reject', '<script>alerta</script><b> </b>'],
]);

test('aprobar deja la solicitud aprobada y avisa al estudiante', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.approve', $solicitud))
        ->assertSessionHas('revision_resultado.titulo', 'Aprobación exitosa');

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA)
        ->and(Observacion::count())->toBe(0);

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => $aviso->tipo === SolicitudRevisada::APROBADA);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Aprobación exitosa')
        ->assertSee('Esta solicitud ya está cerrada.');
});

test('rechazar guarda el motivo y avisa al estudiante', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.reject', $solicitud), ['motivo' => '<p>El contrato no acredita la antigüedad.</p>'])
        ->assertSessionHas('revision_resultado.titulo', 'Solicitud rechazada');

    expect(estadoDe($solicitud))->toBe(Estado::RECHAZADA)
        ->and(Observacion::sole()->tipo)->toBe(Observacion::TIPO_MOTIVO_RECHAZO);

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => $aviso->tipo === SolicitudRevisada::RECHAZADA);

    $this->actingAs($solicitud->estudiante->usuario)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('Motivo del rechazo')
        ->assertSee('El contrato no acredita la antigüedad.');
});

test('solo se puede cambiar desde el estado que corresponde', function (string $estado, string $ruta) {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, $estado);
    $nombre = Estado::porCodigo($estado)->nombre;

    $this->actingAs($this->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->post(route($ruta, $solicitud), ['comentario' => 'Texto', 'motivo' => 'Texto'])
        ->assertSessionHasErrors(['estado' => "La solicitud cambió de estado mientras la revisabas (ahora está «{$nombre}»). Revisa el estado actual antes de continuar."]);

    expect(estadoDe($solicitud))->toBe($estado);
    Notification::assertNothingSent();
})->with([
    'aprobar sin tomarla' => [Estado::RECEPCIONADO, 'staff.practices.approve'],
    'corregir sin tomarla' => [Estado::RECEPCIONADO, 'staff.practices.request-correction'],
    'tomar una ya tomada' => [Estado::EN_REVISION, 'staff.practices.take'],
    'aprobar mientras espera al estudiante' => [Estado::REQUIERE_CORRECCION, 'staff.practices.approve'],
    'corregir de nuevo mientras espera al estudiante' => [Estado::REQUIERE_CORRECCION, 'staff.practices.request-correction'],
    'rechazar una aprobada' => [Estado::APROBADA, 'staff.practices.reject'],
    'aprobar una rechazada' => [Estado::RECHAZADA, 'staff.practices.approve'],
]);

test('en estados cerrados no hay menú', function (string $estado) {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, $estado);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Esta solicitud ya está cerrada.')
        ->assertDontSee('Presiona para cambiar estado')
        ->assertDontSee('Comentario obligatorio');
})->with([Estado::APROBADA, Estado::RECHAZADA]);

test('mientras espera al estudiante, quien puede resolver solo puede rechazar', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::REQUIERE_CORRECCION);

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Presiona para cambiar estado')
        ->assertSee(route('staff.practices.reject', $solicitud))
        ->assertSee('Motivo del rechazo (obligatorio)')
        ->assertDontSee(route('staff.practices.approve', $solicitud))
        ->assertDontSee('Solicitar corrección')
        ->assertDontSee('Comentario obligatorio');
});

test('rechazar mientras espera al estudiante cierra la solicitud y avisa', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::REQUIERE_CORRECCION);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.reject', $solicitud), ['motivo' => '<p>No respondió dentro del plazo.</p>'])
        ->assertSessionHas('revision_resultado.titulo', 'Solicitud rechazada');

    expect(estadoDe($solicitud))->toBe(Estado::RECHAZADA)
        ->and(Observacion::sole()->tipo)->toBe(Observacion::TIPO_MOTIVO_RECHAZO)
        ->and(BitacoraAuditoria::where('accion', 'cambiar_estado_solicitud')->first()->detalle)
        ->toMatchArray(['antes' => Estado::REQUIERE_CORRECCION, 'despues' => Estado::RECHAZADA]);

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => $aviso->tipo === SolicitudRevisada::RECHAZADA);
});

test('sin la casilla "aprobar o rechazar", mientras espera al estudiante no hay menú', function () {
    quitarCasilla(Rol::COORDINADOR, Permiso::SOLICITUDES_RESOLVER);
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::REQUIERE_CORRECCION);

    $this->actingAs(coordinadorDe('Ingeniería en Informática'))
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Esperando las correcciones del estudiante.')
        ->assertDontSee('Presiona para cambiar estado')
        ->assertDontSee(route('staff.practices.reject', $solicitud));
});

test('sin la casilla "aprobar o rechazar" el rol solo toma y pide correcciones', function () {
    quitarCasilla(Rol::COORDINADOR, Permiso::SOLICITUDES_RESOLVER);
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($coordinador)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Solicitar corrección')
        ->assertDontSee(route('staff.practices.approve', $solicitud))
        ->assertDontSee(route('staff.practices.reject', $solicitud));

    $this->actingAs($coordinador)->post(route('staff.practices.approve', $solicitud))->assertForbidden();
    $this->actingAs($coordinador)->post(route('staff.practices.reject', $solicitud), ['motivo' => 'x'])->assertForbidden();

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION);

    // Al director no le afecta: la casilla es por rol.
    $this->actingAs($this->revisor)->post(route('staff.practices.approve', $solicitud));
    expect(estadoDe($solicitud))->toBe(Estado::APROBADA);
});

test('sin la casilla "revisar" el rol no toma ni pide correcciones', function () {
    quitarCasilla(Rol::COORDINADOR, Permiso::SOLICITUDES_REVISAR);
    $coordinador = coordinadorDe('Ingeniería en Informática');
    $pendiente = crearSolicitud(crearEstudiante());

    $this->actingAs($coordinador)
        ->get(route('staff.practices.show', $pendiente))
        ->assertSee('No tienes permiso para cambiar el estado.');

    $this->actingAs($coordinador)->post(route('staff.practices.take', $pendiente))->assertForbidden();

    expect(estadoDe($pendiente))->toBe(Estado::RECEPCIONADO);
});

test('no se cambian solicitudes de otras carreras y el estudiante no puede cambiar estados', function () {
    $ajena = crearSolicitud(crearEstudiante('Técnico en Logística'));

    $this->actingAs($this->revisor)->post(route('staff.practices.take', $ajena))->assertNotFound();

    $propia = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $this->actingAs($propia->estudiante->usuario)->post(route('staff.practices.approve', $propia))->assertForbidden();

    expect(estadoDe($ajena))->toBe(Estado::RECEPCIONADO)
        ->and(estadoDe($propia))->toBe(Estado::EN_REVISION);
});

test('el administrador puede cambiar estados de cualquier carrera', function () {
    $solicitud = crearSolicitud(crearEstudiante('Técnico en Logística'));
    $administrador = usuarioConRol(Rol::ADMINISTRADOR);

    $this->actingAs($administrador)->post(route('staff.practices.take', $solicitud));
    $this->actingAs($administrador)->post(route('staff.practices.approve', $solicitud));

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA);
});

test('si el correo falla, el cambio queda guardado y se informa en pantalla', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    // Sin el fake y con un servidor de correo inexistente, el envío lanza un error.
    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'no-existe']);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.approve', $solicitud))
        ->assertSessionHas('revision_resultado.avisado', false);

    // El aviso de la plataforma queda igual: el estudiante lo ve al ingresar.
    expect(estadoDe($solicitud))->toBe(Estado::APROBADA)
        ->and(Notificacion::where('canal', 'correo')->sole()->estado_envio)->toBe('error')
        ->and(Notificacion::where('canal', 'plataforma')->sole()->leida_en)->toBeNull();

    $this->actingAs($this->revisor)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('No se pudo enviar el correo al estudiante.');
});

test('el correo al estudiante va en español, avisa del mensaje sin copiarlo y lleva a su solicitud', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $estudiante = $solicitud->estudiante->usuario;
    $estudiante->update(['nombre' => 'Camila']);

    Notification::swap(new ChannelManager(app()));
    config(['mail.default' => 'array']);

    $this->actingAs($this->revisor)->post(route('staff.practices.request-correction', $solicitud), [
        'comentario' => '<p>Adjunta la ficha <b>firmada</b>.</p><ul><li>Firma del supervisor</li></ul>',
    ]);

    $mensajes = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();
    expect($mensajes)->toHaveCount(1);

    $correo = $mensajes->first()->getOriginalMessage();
    $html = $correo->getHtmlBody();

    expect($correo->getTo()[0]->getAddress())->toBe($estudiante->email)
        ->and($correo->getSubject())->toBe("Tienes un mensaje de observación sobre tu solicitud N.º {$solicitud->folio} - ".config('app.name'))
        ->and($html)->toContain('Hola, Camila')
        ->toContain('Tienes un mensaje de observación en la plataforma referente a tu solicitud de práctica N.º '.$solicitud->folio)
        ->toContain('Ver el mensaje')
        ->toContain(route('student.practices.show', $solicitud).'#observaciones')
        ->toContain('Si el botón «Ver el mensaje» no funciona')
        ->not->toContain('Adjunta la ficha')
        ->not->toContain('Firma del supervisor')
        ->not->toContain('trouble clicking');
});
