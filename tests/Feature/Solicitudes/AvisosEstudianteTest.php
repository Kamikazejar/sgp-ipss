<?php

use App\Models\AdjuntoObservacion;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Notifications\SolicitudRevisada;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| Cada cambio de estado que hace un revisor le llega al estudiante como aviso, en su panel
| y por correo (RF_12). El mensaje del revisor (texto y archivos) se lee en la plataforma:
| el aviso solo dice que lo tiene.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(AdjuntoObservacion::DISCO);
    Notification::fake();

    $this->revisor = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
});

test('al pedir corrección, el estudiante ve el aviso en su panel hasta que abre la solicitud', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.request-correction', $solicitud), ['comentario' => '<p>Falta la firma.</p>']);

    $this->actingAs($estudiante)
        ->get(route('student.dashboard'))
        ->assertSee('Tienes 1 aviso nuevo')
        ->assertSee("Tienes un mensaje de observación sobre tu solicitud N.º {$solicitud->folio}")
        ->assertSee(route('student.practices.show', $solicitud).'#observaciones', false);

    $this->actingAs($estudiante)
        ->get(route('student.practices.show', $solicitud))
        ->assertSee('Falta la firma.');

    expect(Notificacion::where('canal', Notificacion::CANAL_PLATAFORMA)->sole()->leida_en)->not->toBeNull();

    $this->actingAs($estudiante)
        ->get(route('student.dashboard'))
        ->assertDontSee('aviso nuevo')
        ->assertDontSee('avisos nuevos');
});

test('abrir una solicitud no marca como vistos los avisos de otra', function () {
    $estudiante = crearEstudiante();
    $primera = crearSolicitud($estudiante, Modalidad::CLINICA, Estado::RECHAZADA);
    $segunda = crearSolicitud($estudiante, Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)->post(route('staff.practices.approve', $segunda));

    $this->actingAs($estudiante->usuario)->get(route('student.practices.show', $primera))->assertOk();

    $this->actingAs($estudiante->usuario)
        ->get(route('student.dashboard'))
        ->assertSee('Tienes 1 aviso nuevo')
        ->assertSee("Tu solicitud N.º {$segunda->folio} ha cambiado de estado: Aprobada");
});

test('cuando la toman en revisión, el panel dice que cambió de estado y lleva a la solicitud (RF_12)', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($this->revisor)->post(route('staff.practices.take', $solicitud));

    $this->actingAs($estudiante)
        ->get(route('student.dashboard'))
        ->assertSee('Tienes 1 aviso nuevo')
        ->assertSee("Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: En revisión")
        ->assertSee('href="'.route('student.practices.show', $solicitud).'"', false);

    // Al abrir la solicitud, el aviso queda visto.
    $this->actingAs($estudiante)->get(route('student.practices.show', $solicitud))->assertOk();
    $this->actingAs($estudiante)->get(route('student.dashboard'))->assertDontSee('aviso nuevo');
});

test('si cambió dos veces antes de que entrara, el panel muestra solo el último cambio; los correos salen los dos', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($this->revisor)->post(route('staff.practices.take', $solicitud));
    $this->travel(5)->minutes();
    $this->actingAs($this->revisor)->post(route('staff.practices.approve', $solicitud));

    $this->actingAs($estudiante)
        ->get(route('student.dashboard'))
        ->assertSee('Tienes 1 aviso nuevo')
        ->assertSee("Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: Aprobada")
        ->assertDontSee('ha cambiado de estado: En revisión');

    expect(Notificacion::where('canal', Notificacion::CANAL_CORREO)->pluck('asunto')->all())->toBe([
        "Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: En revisión",
        "Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: Aprobada",
    ]);
});

test('con avisos de varias solicitudes, muestra el último cambio de cada una, el más reciente primero', function () {
    $estudiante = crearEstudiante();
    $primera = crearSolicitud($estudiante);
    $segunda = crearSolicitud($estudiante);

    $this->actingAs($this->revisor)->post(route('staff.practices.take', $primera));
    $this->travel(1)->minutes();
    $this->actingAs($this->revisor)->post(route('staff.practices.take', $segunda));
    $this->travel(1)->minutes();
    $this->actingAs($this->revisor)
        ->post(route('staff.practices.request-correction', $primera), ['comentario' => '<p>Falta la firma.</p>']);

    $this->actingAs($estudiante->usuario)
        ->get(route('student.dashboard'))
        ->assertSee('Tienes 2 avisos nuevos')
        ->assertSeeInOrder([
            "Tienes un mensaje de observación sobre tu solicitud N.º {$primera->folio}",
            "Tu solicitud N.º {$segunda->folio} ha cambiado de estado: En revisión",
        ])
        ->assertDontSee("Tu solicitud N.º {$primera->folio} ha cambiado de estado");
});

test('el correo de «En revisión» dice el estado nuevo y lleva a la solicitud', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $correo = (new SolicitudRevisada($solicitud, SolicitudRevisada::EN_REVISION))->toMail($solicitud->estudiante->usuario);

    expect($correo->subject)->toBe("Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: En revisión - ".config('app.name'))
        ->and($correo->introLines)->toBe([
            "Tu solicitud de práctica N.º {$solicitud->folio} ha cambiado de estado: ahora está «En revisión».",
            'Un revisor está revisando tus antecedentes y documentos. Te avisaremos en la plataforma y por correo '
                .'cuando la apruebe, la rechace o te pida alguna corrección.',
        ])
        ->and($correo->actionText)->toBe('Ver mi solicitud')
        ->and($correo->actionUrl)->toBe(route('student.practices.show', $solicitud));
});

test('el asunto de cada aviso dice el estado en que quedó la solicitud; el de corrección, que hay un mensaje', function (string $tipo, string $estado, string $asunto) {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, $estado);

    expect((new SolicitudRevisada($solicitud, $tipo))->asunto())->toBe(str_replace('{folio}', $solicitud->folio, $asunto));
})->with([
    'en revisión' => [SolicitudRevisada::EN_REVISION, Estado::EN_REVISION, 'Tu solicitud N.º {folio} ha cambiado de estado: En revisión'],
    'corrección' => [SolicitudRevisada::CORRECCION, Estado::REQUIERE_CORRECCION, 'Tienes un mensaje de observación sobre tu solicitud N.º {folio}'],
    'aprobada' => [SolicitudRevisada::APROBADA, Estado::APROBADA, 'Tu solicitud N.º {folio} ha cambiado de estado: Aprobada'],
    'rechazada' => [SolicitudRevisada::RECHAZADA, Estado::RECHAZADA, 'Tu solicitud N.º {folio} ha cambiado de estado: Rechazada'],
]);

test('cada estudiante ve solo sus avisos', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $otro = crearEstudiante();

    $this->actingAs($this->revisor)->post(route('staff.practices.approve', $solicitud));

    $this->actingAs($otro->usuario)
        ->get(route('student.dashboard'))
        ->assertDontSee('aviso nuevo')
        ->assertDontSee($solicitud->folio);
});

test('el correo de corrección avisa que hay un mensaje en la plataforma, sin copiarlo', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::REQUIERE_CORRECCION);
    $correo = (new SolicitudRevisada($solicitud, SolicitudRevisada::CORRECCION, 2))->toMail($solicitud->estudiante->usuario);

    expect($correo->subject)->toBe("Tienes un mensaje de observación sobre tu solicitud N.º {$solicitud->folio} - ".config('app.name'))
        ->and($correo->introLines)->toBe([
            "Tienes un mensaje de observación en la plataforma referente a tu solicitud de práctica N.º {$solicitud->folio}. "
                .'La solicitud quedó «Pendiente de estudiante»: ingresa para ver qué debes corregir.',
            'El mensaje incluye 2 archivos adjuntos, que puedes descargar desde la plataforma.',
        ])
        ->and($correo->actionText)->toBe('Ver el mensaje')
        ->and($correo->actionUrl)->toBe(route('student.practices.show', $solicitud).'#observaciones');
});

test('el correo de rechazo avisa del mensaje con el motivo y que puede inscribir otra', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::RECHAZADA);
    $correo = (new SolicitudRevisada($solicitud, SolicitudRevisada::RECHAZADA))->toMail($solicitud->estudiante->usuario);

    expect($correo->introLines)->toBe([
        "Tu solicitud de práctica N.º {$solicitud->folio} fue rechazada. "
            .'Tienes un mensaje de observación en la plataforma con el motivo del rechazo.',
        'Puedes inscribir una nueva solicitud mientras el periodo de inscripción esté abierto.',
    ])->and($correo->actionText)->toBe('Ver el mensaje');
});

test('el correo de aprobación lleva a la solicitud y, en la Clínica, indica el próximo paso: formar el equipo', function () {
    $this->travelTo(now()->setDate(2026, 9, 10)->setTime(10, 0));
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::APROBADA);
    $correo = (new SolicitudRevisada($solicitud, SolicitudRevisada::APROBADA))->toMail($solicitud->estudiante->usuario);

    expect($correo->introLines)->toBe([
        "Tu solicitud de práctica N.º {$solicitud->folio} fue aprobada.",
        'Próximo paso: ingresa a «Mi equipo» en la plataforma y crea un equipo o únete a uno de tu carrera para cursar '
            .'el Taller de Integración, hasta el 25/09/2026, cierre de la inscripción. Si no lo haces, Coordinación te ubicará en uno.',
    ])
        ->and($correo->actionText)->toBe('Ver mi solicitud')
        ->and($correo->actionUrl)->toBe(route('student.practices.show', $solicitud));

    // Cerrada la inscripción, lo ubica Coordinación.
    $this->travelTo(now()->setDate(2026, 9, 26)->setTime(10, 0));

    expect((new SolicitudRevisada($solicitud, SolicitudRevisada::APROBADA))->toMail($solicitud->estudiante->usuario)->introLines[1])
        ->toBe('La inscripción ya cerró: Coordinación te ubicará en un equipo para cursar el Taller de Integración. Lo verás en «Mi equipo», en la plataforma.');
});

test('el texto del comentario no queda en el aviso: se lee en la plataforma', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)
        ->post(route('staff.practices.reject', $solicitud), ['motivo' => '<p>El contrato no acredita la antigüedad.</p>']);

    expect(Notificacion::pluck('mensaje')->unique()->sole())
        ->toContain('Tienes un mensaje de observación en la plataforma con el motivo del rechazo.')
        ->not->toContain('El contrato no acredita la antigüedad.');
});
