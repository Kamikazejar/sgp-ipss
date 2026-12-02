<?php

use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    enInscripcionAbierta();
    Storage::fake(Documento::DISCO);

    $this->estudiante = crearEstudiante();
    $this->usuario = $this->estudiante->usuario;
});

function periodoAnterior(): PeriodoAcademico
{
    return PeriodoAcademico::create([
        'anio' => 2025, 'trimestre' => 3,
        'fecha_inicio' => '2025-10-06', 'fecha_fin' => '2025-12-19',
        'apertura_inscripcion' => '2025-08-11', 'cierre_inscripcion' => '2025-09-26',
    ]);
}

test('una solicitud en proceso del mismo periodo bloquea una nueva', function (string $estado) {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, $estado);
    $nombreEstado = Estado::porCodigo($estado)->nombre;

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors(['solicitud' => "Tu solicitud N.º {$solicitud->folio} está en curso (estado «{$nombreEstado}»). "
            .'No puedes enviar otra inscripción mientras siga en proceso. Si es rechazada, podrás inscribirte de nuevo.']);

    expect(Solicitud::count())->toBe(1);
})->with([Estado::PENDIENTE_VALIDACION, Estado::EN_REVISION, Estado::REQUIERE_CORRECCION]);

test('una solicitud de otro periodo que quedó abierta bloquea y pide contactar a coordinación', function (string $estado) {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, $estado, periodoAnterior());
    $nombreEstado = Estado::porCodigo($estado)->nombre;

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors(['solicitud' => "Tu solicitud N.º {$solicitud->folio} del periodo {$solicitud->periodo->nombre} sigue abierta "
            ."(estado «{$nombreEstado}»). Debe cerrarse antes de inscribir una nueva: contacta a coordinación académica para que la cierre."]);

    expect(Solicitud::count())->toBe(1);
})->with([Estado::PENDIENTE_VALIDACION, Estado::REQUIERE_CORRECCION]);

test('una solicitud aprobada en el mismo periodo bloquea una nueva', function () {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CONVENCIONAL, Estado::APROBADA);

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors(['solicitud' => "Tu solicitud N.º {$solicitud->folio} ya fue aprobada en el periodo "
            .periodoT3()->nombre.'. No puedes inscribir otra práctica en el mismo periodo.']);
});

test('el bloqueo aplica a las 4 modalidades', function (string $modalidad) {
    crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', $modalidad), datosSolicitud($modalidad))
        ->assertSessionHasErrors('solicitud');
})->with([Modalidad::CLINICA, Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA, Modalidad::EMPRENDIMIENTO]);

test('después de una rechazada el estudiante puede inscribirse de nuevo', function () {
    crearSolicitud($this->estudiante, Modalidad::CONVENCIONAL, Estado::RECHAZADA);
    crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::RECHAZADA);

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasNoErrors();

    expect(Solicitud::count())->toBe(3);
});

test('una aprobada de otro periodo no bloquea (título intermedio y luego final)', function () {
    crearSolicitud($this->estudiante, Modalidad::CONVENCIONAL, Estado::APROBADA, periodoAnterior());

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasNoErrors();
});

test('las solicitudes de otros estudiantes no bloquean', function () {
    crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasNoErrors();
});

test('el estado actual es el último del historial: una rechazada que vuelve a revisión bloquea', function () {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::RECHAZADA);
    $solicitud->historial()->create([
        'estado_id' => Estado::porCodigo(Estado::EN_REVISION)->id,
        'usuario_id' => usuarioConRol('coordinador')->id,
    ]);

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors('solicitud');
});

test('con una solicitud vigente no se muestra el formulario', function () {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CLINICA]))
        ->assertOk()
        ->assertSee('Ya tienes una solicitud en curso')
        ->assertSee($solicitud->folio)
        ->assertDontSee('name="documentos[ficha_inscripcion]"', false);
});

test('la pantalla explica qué hacer con una solicitud abierta de otro periodo', function () {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::REQUIERE_CORRECCION, periodoAnterior());

    $this->actingAs($this->usuario)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertSee('Tienes una solicitud abierta de otro periodo')
        ->assertSee($solicitud->folio)
        ->assertSee($solicitud->periodo->nombre)
        ->assertSee('contacta a coordinación académica para que la cierre')
        ->assertDontSee('sgp-card');
});
