<?php

use App\Models\Documento;
use App\Models\Modalidad;
use App\Models\Rol;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
| HU-01, escenario 1: al enviar la inscripción, el sistema emite un comprobante con el
| requisito de cumplimiento de 360 horas. El estudiante declara conocerlo antes de enviar.
| El formulario ya no pide el horario de trabajo, y la columna solicitudes.horario ya no existe.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    enInscripcionAbierta();
    Storage::fake(Documento::DISCO);

    $this->estudiante = crearEstudiante();
    $this->usuario = $this->estudiante->usuario;
});

function inscribirComo($usuario, string $modalidad, ?array $datos = null)
{
    return test()->actingAs($usuario)->post(route('student.practices.store', $modalidad), $datos ?? datosSolicitud($modalidad));
}

function formularioDe(string $modalidad)
{
    return test()->actingAs(test()->usuario)->get(route('student.practices.create', ['modalidad' => $modalidad]));
}

dataset('modalidades con horas', [Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA, Modalidad::EMPRENDIMIENTO]);

test('el formulario destaca las 360 horas y pide la declaración, sin el horario de trabajo', function (string $modalidad) {
    formularioDe($modalidad)
        ->assertOk()
        ->assertSee('sgp-advertencia sgp-advertencia-horas', false)
        ->assertSee('Esta modalidad exige 360 horas de práctica.')
        ->assertSeeInOrder(['name="declara_horas"', 'Declaro conocer que debo cumplir', '360 horas de práctica', 'Enviar solicitud'], false)
        ->assertDontSee('name="horario"', false)
        ->assertDontSee('Horario de trabajo');
})->with('modalidades con horas');

test('la clínica no tiene horas: ni aviso ni declaración', function () {
    formularioDe(Modalidad::CLINICA)
        ->assertOk()
        ->assertDontSee('Esta modalidad exige')
        ->assertDontSee('name="declara_horas"', false);
});

test('sin marcar la declaración, la solicitud no se envía', function (string $modalidad) {
    $datos = datosSolicitud($modalidad);
    unset($datos['declara_horas']);

    inscribirComo($this->usuario, $modalidad, $datos)->assertSessionHasErrors([
        'declara_horas' => 'Para enviar la solicitud, marca la casilla que declara que conoces el requisito de 360 horas de práctica.',
    ]);

    inscribirComo($this->usuario, $modalidad, [...$datos, 'declara_horas' => '0'])->assertSessionHasErrors('declara_horas');

    expect(Solicitud::count())->toBe(0);
})->with('modalidades con horas');

test('la clínica se envía sin declaración', function () {
    inscribirComo($this->usuario, Modalidad::CLINICA)->assertSessionHasNoErrors();

    expect(Solicitud::count())->toBe(1);
});

test('el horario ya no se guarda: si llega, se ignora y la columna ya no existe', function () {
    inscribirComo($this->usuario, Modalidad::CONVENCIONAL, [
        ...datosSolicitud(Modalidad::CONVENCIONAL),
        'horario' => 'Lunes a viernes, 09:00 a 18:00',
    ])->assertSessionHasNoErrors();

    expect(Solicitud::count())->toBe(1)
        ->and(Schema::hasColumn('solicitudes', 'horario'))->toBeFalse();
});

test('al enviar, el mensaje y la solicitud llevan al comprobante', function () {
    inscribirComo($this->usuario, Modalidad::CONVENCIONAL);
    $solicitud = Solicitud::sole();
    $comprobante = route('student.practices.receipt', $solicitud);

    $this->get(route('student.practices.show', $solicitud))
        ->assertOk()
        ->assertSee('Comprobante de inscripción →')
        ->assertSee($comprobante, false);

    $this->withSession(['practice_success' => 'Solicitud enviada.'])
        ->get(route('student.practices.show', $solicitud))
        ->assertSeeInOrder(['Solicitud enviada.', 'Ver e imprimir el comprobante de inscripción →']);
});

test('el comprobante muestra la recepción, los datos y el requisito de 360 horas declarado', function () {
    inscribirComo($this->usuario, Modalidad::CONVENCIONAL);
    $solicitud = Solicitud::sole();

    $this->get(route('student.practices.receipt', $solicitud))
        ->assertOk()
        ->assertSee('Imprimir o guardar como PDF')
        ->assertSee('onclick="window.print()"', false)
        ->assertSee('class="sgp-comprobante-acciones sgp-no-imprimir"', false)
        ->assertSeeInOrder([
            'Comprobante de inscripción de práctica profesional',
            'Solicitud N.º', $solicitud->folio,
            'Recibida el', $solicitud->created_at->format('d/m/Y'),
            'Taller de Integración + Práctica Convencional',
            'Recepcionado',
            $this->usuario->nombre_completo, $this->estudiante->rut, 'Ingeniería en Informática',
            'Empresa Tecnológica SpA', 'Supervisora de Prueba', 'Desarrollador de software',
            'Requisito de cumplimiento',
            'Esta práctica debe completar 360 horas.',
            'Al enviar la solicitud, el estudiante declaró conocer este requisito.',
            'Documentos recibidos', 'ficha.pdf',
            'no significa que esté aprobada',
        ])
        ->assertDontSee('sgp-layout', false); // página para imprimir: sin el menú de la aplicación
});

test('el comprobante de la clínica no tiene requisito de horas ni empresa', function () {
    inscribirComo($this->usuario, Modalidad::CLINICA);

    $this->get(route('student.practices.receipt', Solicitud::sole()))
        ->assertOk()
        ->assertSee('Clínica Tecnológica')
        ->assertDontSee('Requisito de cumplimiento')
        ->assertDontSee('Empresa');
});

test('el comprobante es solo del estudiante dueño de la solicitud', function () {
    inscribirComo($this->usuario, Modalidad::CONVENCIONAL);
    $ruta = route('student.practices.receipt', Solicitud::sole());

    $this->actingAs(crearEstudiante()->usuario)->get($ruta)->assertNotFound();
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get($ruta)->assertForbidden();

    auth()->logout();
    $this->get($ruta)->assertRedirect(route('login'));
});

test('el revisor no ve el enlace al comprobante', function () {
    inscribirComo($this->usuario, Modalidad::CONVENCIONAL);

    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))
        ->get(route('staff.practices.show', Solicitud::sole()))
        ->assertOk()
        ->assertDontSee('Comprobante de inscripción');
});
