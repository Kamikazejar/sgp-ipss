<?php

use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    $this->estudiante = crearEstudiante();
    $this->usuario = $this->estudiante->usuario;
});

test('el estudiante solo ve sus solicitudes', function () {
    $propia = crearSolicitud($this->estudiante, Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    $ajena = crearSolicitud(crearEstudiante());

    $this->actingAs($this->usuario)
        ->get(route('student.practices.index'))
        ->assertOk()
        ->assertSee($propia->folio)
        ->assertSee('En revisión')
        ->assertSee('Taller de Integración + Práctica Convencional')
        ->assertDontSee($ajena->folio);
});

test('sin solicitudes se muestra el estado vacío', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.index'))
        ->assertOk()
        ->assertSee('No tienes solicitudes registradas');
});

test('el estudiante ve el detalle, los documentos y el historial de su solicitud', function () {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::REQUIERE_CORRECCION);
    adjuntarDocumento($solicitud, 'ficha_inscripcion', 'mi-ficha.pdf');

    $this->actingAs($this->usuario)
        ->get(route('student.practices.show', $solicitud))
        ->assertOk()
        ->assertSee($solicitud->folio)
        ->assertSee('Clínica Tecnológica (Taller de Integración)')
        ->assertSee('mi-ficha.pdf')
        ->assertSee('Ficha de inscripción')
        ->assertSee('Pendiente de validación')
        ->assertSee('Requiere corrección')
        ->assertDontSee('RUT empresa');
});

test('el estudiante descarga su documento con el nombre original', function () {
    $solicitud = crearSolicitud($this->estudiante);
    $documento = adjuntarDocumento($solicitud, 'ficha_inscripcion', 'mi-ficha.pdf');

    $this->actingAs($this->usuario)
        ->get(route('student.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documento->id]))
        ->assertOk()
        ->assertDownload('mi-ficha.pdf');
});

test('una solicitud ajena y sus documentos responden 404', function () {
    $ajena = crearSolicitud(crearEstudiante());
    $documento = adjuntarDocumento($ajena);

    $this->actingAs($this->usuario)->get(route('student.practices.show', $ajena))->assertNotFound();
    $this->actingAs($this->usuario)
        ->get(route('student.practices.documents.download', ['solicitud' => $ajena->id, 'documento' => $documento->id]))
        ->assertNotFound();
});

test('el documento debe pertenecer a la solicitud indicada', function () {
    $primera = crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::RECHAZADA);
    $segunda = crearSolicitud($this->estudiante);
    $documentoDeLaPrimera = adjuntarDocumento($primera);

    $this->actingAs($this->usuario)
        ->get(route('student.practices.documents.download', ['solicitud' => $segunda->id, 'documento' => $documentoDeLaPrimera->id]))
        ->assertNotFound();
});

test('un archivo que falta en el disco responde 404', function () {
    $solicitud = crearSolicitud($this->estudiante);
    $documento = adjuntarDocumento($solicitud);
    Storage::disk(Documento::DISCO)->delete($documento->ruta_almacenamiento);

    $this->actingAs($this->usuario)
        ->get(route('student.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documento->id]))
        ->assertNotFound();
});

test('solicitudes o documentos inexistentes responden 404', function () {
    $solicitud = crearSolicitud($this->estudiante);

    $this->actingAs($this->usuario)->get(route('student.practices.show', 999))->assertNotFound();
    $this->actingAs($this->usuario)
        ->get(route('student.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => 999]))
        ->assertNotFound();
});

test('otros roles no acceden al seguimiento del estudiante', function (string $rol) {
    $solicitud = crearSolicitud($this->estudiante);

    $this->actingAs(usuarioConRol($rol))->get(route('student.practices.index'))->assertForbidden();
    $this->actingAs(usuarioConRol($rol))->get(route('student.practices.show', $solicitud))->assertForbidden();
})->with(['coordinador', 'director']);

test('los invitados son enviados al login', function () {
    $this->get(route('student.practices.index'))->assertRedirect(route('login'));
});
