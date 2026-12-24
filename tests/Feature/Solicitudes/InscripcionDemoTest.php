<?php

use App\Models\Documento;
use App\Models\Modalidad;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Storage;

/*
| INSCRIPCION_ABIERTA_DEMO: en la demostración local, el periodo activo recibe
| inscripciones aunque sus fechas hayan pasado, mientras su trimestre no termine.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    // Después del cierre real del T3-2026 (25-09).
    $this->travelTo(now()->setDate(2026, 12, 6)->setTime(10, 0));

    $this->estudiante = crearEstudiante();
});

function conInscripcionDemo(bool $activa, string $entorno = 'local'): void
{
    config(['sgp.inscripcion_abierta_demo' => $activa]);
    app()->detectEnvironment(fn () => $entorno);

    // Fuera del entorno "testing" Laravel vuelve a exigir el token CSRF en los formularios.
    test()->withoutMiddleware(PreventRequestForgery::class);
}

test('con el interruptor, en local, el periodo activo recibe inscripciones fuera de fecha', function () {
    conInscripcionDemo(true);

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertOk()
        ->assertSee('Periodo T3-2026')
        ->assertSee('inscripción abierta para la demostración.')
        ->assertDontSee('La inscripción no está abierta');

    $this->actingAs($this->estudiante->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasNoErrors();

    expect($this->estudiante->solicitudes()->sole()->periodo->nombre)->toBe('T3-2026');
});

test('el interruptor no tiene efecto fuera del entorno local', function () {
    conInscripcionDemo(true, 'production');

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertSee('La inscripción no está abierta');

    $this->actingAs($this->estudiante->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors('solicitud');

    expect($this->estudiante->solicitudes()->count())->toBe(0);
});

test('sin el interruptor se respetan las fechas, también en local', function () {
    conInscripcionDemo(false);

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertSee('La inscripción no está abierta');
});

test('dentro de las fechas reales se muestra el cierre real aunque el interruptor esté activo', function () {
    conInscripcionDemo(true);
    enInscripcionAbierta();

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertSee('inscripción abierta hasta el 25/09/2026.')
        ->assertDontSee('para la demostración');
});

test('el interruptor nunca inscribe en un periodo terminado', function () {
    conInscripcionDemo(true);

    // El T3-2026 terminó el 20-12-2026; sigue activo, pero ya no recibe inscripciones.
    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertSee('La inscripción no está abierta');

    $this->actingAs($this->estudiante->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors('solicitud');

    expect($this->estudiante->solicitudes()->count())->toBe(0);

    // Su último día todavía la recibe.
    $this->travelTo(now()->setDate(2026, 12, 20)->setTime(23, 0));

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertSee('inscripción abierta para la demostración.');
});

test('sin un periodo activo no hay inscripción, aunque el interruptor esté activo', function () {
    conInscripcionDemo(true);
    periodoT3()->update(['activo' => false]);

    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.create'))
        ->assertSee('La inscripción no está abierta');
});
