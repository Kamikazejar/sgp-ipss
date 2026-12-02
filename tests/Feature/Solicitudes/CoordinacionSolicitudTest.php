<?php

use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    $this->coordinador = coordinadorDe('Ingeniería en Informática');
});

test('el coordinador solo ve las solicitudes de sus carreras', function () {
    $deSuCarrera = crearSolicitud(crearEstudiante('Ingeniería en Informática'));
    $deOtraCarrera = crearSolicitud(crearEstudiante('Técnico en Logística'));

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.index'))
        ->assertOk()
        ->assertSee($deSuCarrera->folio)
        ->assertSee($deSuCarrera->estudiante->rut)
        ->assertDontSee($deOtraCarrera->folio);
});

test('un coordinador sin carreras a cargo no ve solicitudes', function () {
    crearSolicitud(crearEstudiante());

    $this->actingAs(coordinadorDe())
        ->get(route('coordinator.practices.index'))
        ->assertOk()
        ->assertSee('No se encontraron solicitudes');
});

test('el coordinador filtra por modalidad y por estado', function () {
    $clinica = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $convencional = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::PENDIENTE_VALIDACION);
    $rechazada = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::RECHAZADA);

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.index', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertSee($convencional->folio)
        ->assertSee($rechazada->folio)
        ->assertDontSee($clinica->folio);

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.index', ['estado' => Estado::PENDIENTE_VALIDACION]))
        ->assertSee($convencional->folio)
        ->assertDontSee($clinica->folio)
        ->assertDontSee($rechazada->folio);

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.index', ['modalidad' => Modalidad::CONVENCIONAL, 'estado' => Estado::RECHAZADA]))
        ->assertSee($rechazada->folio)
        ->assertDontSee($convencional->folio)
        ->assertDontSee($clinica->folio);
});

test('los filtros inválidos se rechazan', function () {
    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.index', ['modalidad' => 'inventada', 'estado' => 'preaprobada']))
        ->assertSessionHasErrors(['modalidad', 'estado']);
});

test('el coordinador revisa el detalle y descarga documentos de su carrera', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $documento = adjuntarDocumento($solicitud, 'ficha_inscripcion', 'ficha-estudiante.pdf');

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.show', $solicitud))
        ->assertOk()
        ->assertSee($solicitud->estudiante->rut)
        ->assertSee('ficha-estudiante.pdf')
        ->assertSee('Volver a solicitudes recibidas');

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documento->id]))
        ->assertOk()
        ->assertDownload('ficha-estudiante.pdf');
});

test('una solicitud de otra carrera responde 404 al coordinador', function () {
    $solicitud = crearSolicitud(crearEstudiante('Técnico en Logística'));
    $documento = adjuntarDocumento($solicitud);

    $this->actingAs($this->coordinador)->get(route('coordinator.practices.show', $solicitud))->assertNotFound();
    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documento->id]))
        ->assertNotFound();
});

test('un documento de otra solicitud o sin archivo responde 404', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $otra = crearSolicitud(crearEstudiante());
    $documentoDeOtra = adjuntarDocumento($otra);
    $sinArchivo = adjuntarDocumento($solicitud);
    Storage::disk(Documento::DISCO)->delete($sinArchivo->ruta_almacenamiento);

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documentoDeOtra->id]))
        ->assertNotFound();

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $sinArchivo->id]))
        ->assertNotFound();
});

test('el panel de coordinación funciona fuera del entorno local', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->actingAs($this->coordinador)
        ->get(route('coordinator.practices.index'))
        ->assertOk();
});

test('otros roles no acceden a coordinación', function (string $rol) {
    $solicitud = crearSolicitud(crearEstudiante());
    $usuario = $rol === 'estudiante' ? crearEstudiante()->usuario : usuarioConRol($rol);

    $this->actingAs($usuario)->get(route('coordinator.practices.index'))->assertForbidden();
    $this->actingAs($usuario)->get(route('coordinator.practices.show', $solicitud))->assertForbidden();
})->with(['estudiante', 'director']);

test('los invitados son enviados al login', function () {
    $this->get(route('coordinator.practices.index'))->assertRedirect(route('login'));
});
