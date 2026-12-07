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

test('director y coordinador solo ven las solicitudes de sus carreras', function (string $rol) {
    $deSuCarrera = crearSolicitud(crearEstudiante('Ingeniería en Informática'));
    $deOtraCarrera = crearSolicitud(crearEstudiante('Técnico en Logística'));
    $documento = adjuntarDocumento($deSuCarrera, 'ficha_inscripcion', 'ficha-estudiante.pdf');

    $funcionario = funcionarioDe($rol, 'Ingeniería en Informática');

    $this->actingAs($funcionario)
        ->get(route('staff.practices.index'))
        ->assertOk()
        ->assertSee($deSuCarrera->folio)
        ->assertSee($deSuCarrera->estudiante->rut)
        ->assertDontSee($deOtraCarrera->folio);

    $this->actingAs($funcionario)
        ->get(route('staff.practices.show', $deSuCarrera))
        ->assertOk();

    $this->actingAs($funcionario)
        ->get(route('staff.practices.documents.download', ['solicitud' => $deSuCarrera->id, 'documento' => $documento->id]))
        ->assertOk();

    $this->actingAs($funcionario)
        ->get(route('staff.practices.show', $deOtraCarrera))
        ->assertNotFound();
})->with(['coordinador', 'director']);

test('el administrador ve las solicitudes de todas las carreras', function () {
    // Es soporte: no tiene carreras a cargo y aun así ve todo.
    $informatica = crearSolicitud(crearEstudiante('Ingeniería en Informática'));
    $logistica = crearSolicitud(crearEstudiante('Técnico en Logística'));

    $administrador = usuarioConRol('administrador');

    $this->actingAs($administrador)
        ->get(route('staff.practices.index'))
        ->assertOk()
        ->assertSee($informatica->folio)
        ->assertSee($logistica->folio);

    $this->actingAs($administrador)
        ->get(route('staff.practices.show', $logistica))
        ->assertOk();
});

test('un coordinador sin carreras a cargo no ve solicitudes', function () {
    crearSolicitud(crearEstudiante());

    $this->actingAs(coordinadorDe())
        ->get(route('staff.practices.index'))
        ->assertOk()
        ->assertSee('No se encontraron solicitudes');
});

test('el coordinador filtra por modalidad y por estado', function () {
    $clinica = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $convencional = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::RECEPCIONADO);
    $rechazada = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::RECHAZADA);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertSee($convencional->folio)
        ->assertSee($rechazada->folio)
        ->assertDontSee($clinica->folio);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['estado' => Estado::RECEPCIONADO]))
        ->assertSee($convencional->folio)
        ->assertDontSee($clinica->folio)
        ->assertDontSee($rechazada->folio);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['modalidad' => Modalidad::CONVENCIONAL, 'estado' => Estado::RECHAZADA]))
        ->assertSee($rechazada->folio)
        ->assertDontSee($convencional->folio)
        ->assertDontSee($clinica->folio);
});

test('un filtro inválido se ignora y se avisa en la lista, sin devolver a la página anterior', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    $this->actingAs($this->coordinador)
        ->from(route('staff.dashboard'))
        ->get(route('staff.practices.index', ['modalidad' => 'inventada', 'estado' => 'preaprobada']))
        ->assertOk()
        ->assertSee('La modalidad seleccionada no es válida. Se muestran las solicitudes sin ese filtro.')
        ->assertSee('El estado seleccionado no es válido. Se muestran las solicitudes sin ese filtro.')
        ->assertSee($solicitud->folio);
});

test('la tarjeta "Recepcionadas" del panel lleva a la lista filtrada', function () {
    $recepcionada = crearSolicitud(crearEstudiante());
    $enRevision = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $enlace = route('staff.practices.index', ['estado' => Estado::RECEPCIONADO]);

    $this->actingAs($this->coordinador)
        ->get(route('staff.dashboard'))
        ->assertSee($enlace, false);

    $this->actingAs($this->coordinador)
        ->get($enlace)
        ->assertOk()
        ->assertSee($recepcionada->folio)
        ->assertDontSee($enRevision->folio);
});

test('el coordinador revisa el detalle y descarga documentos de su carrera', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $documento = adjuntarDocumento($solicitud, 'ficha_inscripcion', 'ficha-estudiante.pdf');

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.show', $solicitud))
        ->assertOk()
        ->assertSee($solicitud->estudiante->rut)
        ->assertSee('ficha-estudiante.pdf')
        ->assertSee('Volver a solicitudes recibidas');

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documento->id]))
        ->assertOk()
        ->assertDownload('ficha-estudiante.pdf');
});

test('una solicitud de otra carrera responde 404 al coordinador', function () {
    $solicitud = crearSolicitud(crearEstudiante('Técnico en Logística'));
    $documento = adjuntarDocumento($solicitud);

    $this->actingAs($this->coordinador)->get(route('staff.practices.show', $solicitud))->assertNotFound();
    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documento->id]))
        ->assertNotFound();
});

test('un documento de otra solicitud o sin archivo responde 404', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $otra = crearSolicitud(crearEstudiante());
    $documentoDeOtra = adjuntarDocumento($otra);
    $sinArchivo = adjuntarDocumento($solicitud);
    Storage::disk(Documento::DISCO)->delete($sinArchivo->ruta_almacenamiento);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $documentoDeOtra->id]))
        ->assertNotFound();

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.documents.download', ['solicitud' => $solicitud->id, 'documento' => $sinArchivo->id]))
        ->assertNotFound();
});

test('el panel de coordinación funciona fuera del entorno local', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index'))
        ->assertOk();
});

test('el estudiante no accede a la revisión de solicitudes', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $usuario = crearEstudiante()->usuario;

    $this->actingAs($usuario)->get(route('staff.practices.index'))->assertForbidden();
    $this->actingAs($usuario)->get(route('staff.practices.show', $solicitud))->assertForbidden();
});

test('los invitados son enviados al login', function () {
    $this->get(route('staff.practices.index'))->assertRedirect(route('login'));
});

test('las listas filtran apenas se elige una opción', function () {
    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index'))
        ->assertSee('name="modalidad" id="modalidad" x-on:change="$el.form.submit()"', false)
        ->assertSee('name="estado" id="estado" x-on:change="$el.form.submit()"', false);
});

test('un solo campo busca por N.º de solicitud, RUT o nombre del estudiante', function () {
    $buscada = crearSolicitud(crearEstudiante());
    $otra = crearSolicitud(crearEstudiante());

    $buscada->estudiante->update(['rut' => '12345678-5']);
    $buscada->estudiante->usuario->update(['nombre' => 'Valentina', 'apellido_paterno' => 'Rojas', 'apellido_materno' => 'Muñoz']);
    $otra->estudiante->update(['rut' => '98765432-5']);
    $otra->estudiante->usuario->update(['nombre' => 'Tomás', 'apellido_paterno' => 'Pérez', 'apellido_materno' => 'Soto']);

    foreach ([
        $buscada->folio,                        // N.º completo
        strtolower($buscada->folio),            // en minúsculas
        (string) $buscada->id,                  // solo el número
        '12.345.678-5',                         // RUT con puntos
        '12345678',                             // RUT sin dígito verificador
        'valentina rojas',                      // nombre y apellido, en cualquier caso
        'Rojas Valentina',                      // en otro orden
    ] as $termino) {
        $this->actingAs($this->coordinador)
            ->get(route('staff.practices.index', ['buscar' => $termino]))
            ->assertOk()
            ->assertSee($buscada->folio)
            ->assertDontSee($otra->folio);
    }

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['buscar' => 'Inexistente']))
        ->assertSee('No se encontraron solicitudes');
});

test('la búsqueda respeta las carreras a cargo y se combina con los filtros', function () {
    $ajena = crearSolicitud(crearEstudiante('Técnico en Logística'));
    $aprobada = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::APROBADA);

    // (El folio buscado sigue escrito en el buscador; por eso se revisa el total.)
    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['buscar' => $ajena->folio]))
        ->assertSee('Solicitudes registradas (0)')
        ->assertDontSee(route('staff.practices.show', $ajena));

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['buscar' => $aprobada->folio, 'estado' => Estado::RECHAZADA]))
        ->assertSee('Solicitudes registradas (0)');

    // Los comodines de SQL no sirven para traer todo.
    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.index', ['buscar' => '%']))
        ->assertSee($aprobada->folio);
});

test('el botón para volver está arriba y abajo de la solicitud', function () {
    $solicitud = crearSolicitud(crearEstudiante());

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSeeInOrder([
            'Volver a solicitudes recibidas',
            'Solicitud N.º '.$solicitud->folio,
            'Historial de estados',
            'Volver a solicitudes recibidas',
        ]);
});

test('el historial se ordena por fecha, ascendente o descendente', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::APROBADA);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('historial=recientes')
        ->assertSeeInOrder(['Fecha ↑', 'Recepcionado', 'Aprobada']);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.show', ['solicitud' => $solicitud, 'historial' => 'recientes']))
        ->assertSee('historial=antiguos')
        ->assertSeeInOrder(['Fecha ↓', 'Aprobada', 'Recepcionado']);
});

test('una clínica no muestra cargo, horario ni funciones aunque estén guardados', function () {
    $solicitud = crearSolicitud(crearEstudiante());
    $solicitud->update(['cargo' => 'Cargo antiguo', 'horario' => 'Horario antiguo', 'descripcion_funciones' => 'Funciones antiguas']);

    $this->actingAs($this->coordinador)
        ->get(route('staff.practices.show', $solicitud))
        ->assertOk()
        ->assertDontSee('Antecedentes de la práctica')
        ->assertDontSee('Cargo del estudiante')
        ->assertDontSee('Cargo antiguo')
        ->assertDontSee('Funciones antiguas');
});
