<?php

use App\Models\Documento;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    enInscripcionAbierta();
    Storage::fake(Documento::DISCO);

    $this->estudiante = crearEstudiante();
    $this->usuario = $this->estudiante->usuario;
});

test('el estudiante ve las 4 modalidades del formulario oficial', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertSee('Periodo T3-2026')
        ->assertSee('Clínica Tecnológica (Taller de Integración)')
        ->assertSee('Taller de Integración + Práctica Convencional')
        ->assertSee('Taller de Integración + Convalidación Experiencia Profesional')
        ->assertSee('Taller de Integración + Convalidación por Emprendimiento')
        ->assertSee('La práctica debe considerar 360 horas.');
});

test('al elegir una modalidad se muestran sus documentos con las instrucciones', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::EMPRENDIMIENTO]))
        ->assertOk()
        ->assertSee('Certificado de inicio de actividades SII')
        ->assertSee('Documento tributario de ventas (boletas o facturas)')
        ->assertSee('Debe venir firmado por el cliente.')
        ->assertSee('name="documentos[rtm_inicial]"', false)
        ->assertDontSee('name="supervisor_rut"', false);
});

test('la clínica pide solo la ficha, sin empresa ni supervisor', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CLINICA]))
        ->assertOk()
        ->assertSee('name="documentos[ficha_inscripcion]"', false)
        ->assertSee('No requiere firma ni timbre del empleador.')
        ->assertDontSee('name="empresa_rut"', false)
        ->assertDontSee('name="supervisor_rut"', false)
        ->assertDontSee('name="fecha_inicio_practica"', false);
});

test('el formulario muestra los datos del perfil del estudiante', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CLINICA]))
        ->assertSee($this->estudiante->rut)
        ->assertSee('Ingeniería en Informática')
        ->assertSee($this->estudiante->comuna->nombre)
        ->assertSee('Revisa tu carrera antes de enviar.')
        ->assertSee('Esta solicitud la revisarán los directores y coordinadores de Ingeniería en Informática.');
});

test('la pregunta de título intermedio solo aparece en carreras que lo otorgan', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CLINICA]))
        ->assertSee('name="titulo_intermedio"', false);

    $tecnico = crearEstudiante('Técnico en Ciberseguridad');

    $this->actingAs($tecnico->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CLINICA]))
        ->assertOk()
        ->assertDontSee('name="titulo_intermedio"', false);
});

test('una modalidad inexistente se rechaza', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => 'inventada']))
        ->assertSessionHasErrors('modalidad');
});

test('una modalidad inactiva no se muestra ni recibe solicitudes', function () {
    Modalidad::where('codigo', Modalidad::CLINICA)->update(['activa' => false]);

    $this->actingAs($this->usuario)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertDontSee('Clínica Tecnológica (Taller de Integración)');

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertNotFound();
});

test('fuera de la ventana de inscripción no se puede inscribir', function () {
    $this->travelTo(now()->setDate(2026, 12, 1));

    $this->actingAs($this->usuario)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertSee('La inscripción no está abierta')
        ->assertDontSee('Seleccionar modalidad');

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors('solicitud');

    expect($this->estudiante->solicitudes()->count())->toBe(0);
});

test('la solicitud se asocia al periodo con inscripción abierta, no al periodo activo', function () {
    PeriodoAcademico::create([
        'anio' => 2026, 'trimestre' => 2,
        'fecha_inicio' => '2026-06-01', 'fecha_fin' => '2026-09-20',
        'apertura_inscripcion' => '2026-04-01', 'cierre_inscripcion' => '2026-05-15',
        'activo' => true,
    ]);

    $this->actingAs($this->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasNoErrors();

    expect($this->estudiante->solicitudes()->first()->periodo->nombre)->toBe('T3-2026');
});

test('otros roles no pueden inscribir prácticas', function (string $rol) {
    $usuario = usuarioConRol($rol);

    $this->actingAs($usuario)->get(route('student.practices.create'))->assertForbidden();
    $this->actingAs($usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertForbidden();
})->with(['coordinador', 'director']);

test('un estudiante sin perfil completo es enviado a completarlo', function () {
    $sinPerfil = usuarioConRol('estudiante');

    $this->actingAs($sinPerfil)
        ->get(route('student.practices.create'))
        ->assertRedirect(route('student.complete-profile'));
});

test('los invitados son enviados al login', function () {
    $this->get(route('student.practices.create'))->assertRedirect(route('login'));
    $this->post(route('student.practices.store', Modalidad::CLINICA))->assertRedirect(route('login'));
});
