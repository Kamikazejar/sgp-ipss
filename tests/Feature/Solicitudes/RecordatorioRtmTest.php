<?php

use App\Actions\EnviarRecordatoriosRtm;
use App\Models\ConfiguracionInstitucional;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Notifications\RecordatorioRtmFinal;
use App\Notifications\SolicitudRevisada;
use Database\Seeders\ConfiguracionInstitucionalSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

/*
| Convalidación aprobada (HU-02 E2, HU-04 E2): el aviso de aprobación trae las
| instrucciones de EVA, y al empezar el trimestre (08:00) llega el recordatorio de subir
| el RTM final a EVA. T3-2026 del seeder: trimestre del 05-10 al 20-12.
*/

const EVA = 'https://eva.ipss.cl';

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->seed(ConfiguracionInstitucionalSeeder::class);
    ConfiguracionInstitucional::where('clave', 'eva_url')->update(['valor' => EVA]);
    Notification::fake();

    // Después del cierre de la inscripción (25-09) y antes del inicio del trimestre.
    $this->travelTo(now()->setDate(2026, 9, 30)->setTime(15, 0));

    $this->revisor = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
});

function aprobarConvalidacion(string $modalidad = Modalidad::EXPERIENCIA): Solicitud
{
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, Estado::EN_REVISION);

    test()->actingAs(test()->revisor)->post(route('staff.practices.approve', $solicitud))->assertSessionHasNoErrors();

    return $solicitud;
}

function enviarRecordatorios(): int
{
    return app(EnviarRecordatoriosRtm::class)();
}

function recordatoriosDe(Solicitud $solicitud)
{
    return Notificacion::where('solicitud_id', $solicitud->id)->where('tipo', Notificacion::TIPO_RECORDATORIO_RTM)->get();
}

function avisoDeAprobacion(Solicitud $solicitud): string
{
    return Notificacion::where('solicitud_id', $solicitud->id)->where('canal', Notificacion::CANAL_PLATAFORMA)->sole()->mensaje;
}

test('el aviso de aprobación de una convalidación trae EVA y la fecha del RTM final', function (string $modalidad) {
    $solicitud = aprobarConvalidacion($modalidad);

    expect(avisoDeAprobacion($solicitud))->toBe(implode("\n\n", [
        "Tu solicitud de práctica N.º {$solicitud->folio} fue aprobada.",
        'Tu práctica quedó convalidada: no requiere seguro escolar.',
        ConfiguracionInstitucional::valor('eva_instrucciones'),
        'El trimestre T3-2026 empieza el 05/10/2026: desde ese día debes subir tu Registro de Trabajo Mensual (RTM) final, '
            .'firmado, en EVA ('.EVA.'). Ese día te enviaremos un recordatorio.',
    ]));

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => str_contains($aviso->mensaje(), 'Tu práctica quedó convalidada'));
})->with([Modalidad::EXPERIENCIA, Modalidad::EMPRENDIMIENTO]);

test('la convencional y la clínica no traen las indicaciones de EVA', function (string $modalidad) {
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, Estado::EN_REVISION);

    $this->actingAs($this->revisor)->post(route('staff.practices.approve', $solicitud), ['area' => 'Informática', 'datos_revisados' => '1']);

    expect(avisoDeAprobacion($solicitud))->not->toContain('EVA')->not->toContain('convalidada');
})->with([Modalidad::CONVENCIONAL, Modalidad::CLINICA]);

test('el recordatorio llega al iniciar el trimestre, a las 08:00, una sola vez', function () {
    $solicitud = aprobarConvalidacion();
    $estudiante = $solicitud->estudiante->usuario;

    $this->travelTo(now()->setDate(2026, 10, 5)->setTime(7, 59));
    expect(enviarRecordatorios())->toBe(0);

    $this->travelTo(now()->setTime(8, 0));
    expect(enviarRecordatorios())->toBe(1);

    $recordatorios = recordatoriosDe($solicitud);
    $mensaje = 'Hoy empieza el trimestre T3-2026. Como tu práctica quedó convalidada (solicitud N.º '.$solicitud->folio.'), '
        .'debes subir tu Registro de Trabajo Mensual (RTM) final, firmado, en EVA ('.EVA.').';

    expect($recordatorios->pluck('canal')->sort()->values()->all())->toBe([Notificacion::CANAL_CORREO, Notificacion::CANAL_PLATAFORMA])
        ->and($recordatorios->pluck('estado_envio')->unique()->all())->toBe([Notificacion::ENVIO_ENVIADO])
        ->and($recordatorios->first()->programada_para->format('Y-m-d H:i'))->toBe('2026-10-05 08:00')
        ->and($recordatorios->first()->asunto)->toBe("Sube tu RTM final a EVA (solicitud N.º {$solicitud->folio})")
        ->and($recordatorios->first()->mensaje)->toStartWith($mensaje)
        ->and($recordatorios->first()->mensaje)->toContain(ConfiguracionInstitucional::valor('eva_instrucciones'));

    Notification::assertSentToTimes($estudiante, RecordatorioRtmFinal::class, 1);

    // Las pasadas siguientes no lo repiten.
    $this->travelTo(now()->addHours(3));
    expect(enviarRecordatorios())->toBe(0)
        ->and(recordatoriosDe($solicitud))->toHaveCount(2);
});

test('si el envío automático no corrió ese día, sale en la siguiente pasada', function () {
    $solicitud = aprobarConvalidacion();

    $this->travelTo(now()->setDate(2026, 10, 7)->setTime(11, 0));

    expect(enviarRecordatorios())->toBe(1)
        ->and(recordatoriosDe($solicitud)->first()->mensaje)->toStartWith('El trimestre T3-2026 empezó el 05/10/2026.');
});

test('aprobada con el trimestre ya empezado, el aviso de aprobación es el recordatorio y no llega otro', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 0));

    $solicitud = aprobarConvalidacion();

    expect(avisoDeAprobacion($solicitud))->toContain('El trimestre T3-2026 ya empezó (el 05/10/2026): sube cuanto antes tu '
        .'Registro de Trabajo Mensual (RTM) final, firmado, en EVA ('.EVA.').')
        ->and(avisoDeAprobacion($solicitud))->not->toContain('te enviaremos un recordatorio');

    $this->travelTo(now()->addHours(2));
    expect(enviarRecordatorios())->toBe(0);

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $solicitud))
        ->assertSee('No se le envía recordatorio: al aprobarse, el trimestre ya había empezado y el aviso de aprobación lo incluyó.');
});

test('solo las convalidaciones aprobadas reciben el recordatorio', function () {
    $estudiantes = collect(range(1, 5))->map(fn () => crearEstudiante());
    crearSolicitud($estudiantes[0], Modalidad::CONVENCIONAL, Estado::APROBADA);
    crearSolicitud($estudiantes[1], Modalidad::CLINICA, Estado::APROBADA);
    crearSolicitud($estudiantes[2], Modalidad::EXPERIENCIA, Estado::EN_REVISION);
    crearSolicitud($estudiantes[3], Modalidad::EMPRENDIMIENTO, Estado::RECHAZADA);
    $aprobada = crearSolicitud($estudiantes[4], Modalidad::EMPRENDIMIENTO, Estado::APROBADA);

    $this->travelTo(now()->setDate(2026, 10, 5)->setTime(9, 0));

    expect(enviarRecordatorios())->toBe(1)
        ->and(Notificacion::where('tipo', Notificacion::TIPO_RECORDATORIO_RTM)->pluck('solicitud_id')->unique()->all())->toBe([$aprobada->id]);
});

test('si se cambia el inicio del trimestre en «Periodos», el recordatorio lo sigue', function () {
    $solicitud = aprobarConvalidacion();
    $periodo = periodoT3();

    $this->actingAs($this->revisor)->put(route('staff.periods.update', $periodo), [
        'apertura_inscripcion' => '2026-08-12', 'cierre_inscripcion' => '2026-09-25',
        'fecha_inicio' => '2026-10-12', 'fecha_fin' => '2026-12-20',
    ])->assertSessionHasNoErrors();

    $this->travelTo(now()->setDate(2026, 10, 5)->setTime(9, 0));
    expect(enviarRecordatorios())->toBe(0);

    $this->travelTo(now()->setDate(2026, 10, 12)->setTime(8, 0));
    expect(enviarRecordatorios())->toBe(1)
        ->and(recordatoriosDe($solicitud)->first()->programada_para->format('Y-m-d H:i'))->toBe('2026-10-12 08:00');
});

test('con el trimestre terminado ya no se envía', function () {
    aprobarConvalidacion();

    $this->travelTo(now()->setDate(2026, 12, 21)->setTime(9, 0));

    expect(enviarRecordatorios())->toBe(0);
});

test('la solicitud muestra los próximos pasos con el enlace a EVA y el estado del recordatorio', function () {
    $solicitud = aprobarConvalidacion();
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs($estudiante)->get(route('student.practices.show', $solicitud))
        ->assertSee('Próximos pasos')
        ->assertSee('href="'.EVA.'"', false)
        ->assertSee('Ir a EVA →')
        ->assertSeeInOrder(['Tu práctica quedó convalidada: no requiere seguro escolar.', 'Desde el 05/10/2026, inicio del trimestre T3-2026, debes subir',
            'tu Registro de Trabajo Mensual (RTM) final, firmado, en EVA.', ConfiguracionInstitucional::valor('eva_instrucciones')]);

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $solicitud))
        ->assertSee('La plataforma le enviará un recordatorio el 05/10/2026 a las 08:00.');

    $this->travelTo(now()->setDate(2026, 10, 5)->setTime(8, 30));
    $this->actingAs($this->revisor)->get(route('staff.practices.show', $solicitud))
        ->assertSee('El recordatorio está pendiente: sale en la próxima pasada del envío automático, que corre cada hora.');

    enviarRecordatorios();

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $solicitud))
        ->assertSeeInOrder(['Recordatorio enviado el 05/10/2026 a las', '08:30.']);

    $this->actingAs($estudiante)->get(route('student.practices.show', $solicitud))
        ->assertSee('El trimestre T3-2026 ya empezó: sube');
});

test('el recordatorio aparece en el panel del estudiante solo cuando se envía', function () {
    $solicitud = aprobarConvalidacion();
    $estudiante = $solicitud->estudiante->usuario;
    $asunto = "Sube tu RTM final a EVA (solicitud N.º {$solicitud->folio})";

    $this->actingAs($estudiante)->get(route('student.dashboard'))->assertDontSee($asunto);

    $this->travelTo(now()->setDate(2026, 10, 5)->setTime(8, 0));
    enviarRecordatorios();

    // No reemplaza al aviso de la aprobación: los dos se ven.
    $this->actingAs($estudiante)->get(route('student.dashboard'))
        ->assertSee('Tienes 2 avisos nuevos')
        ->assertSeeInOrder([$asunto, "Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: Aprobada"]);
});

test('la convencional no muestra próximos pasos de EVA', function () {
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::APROBADA);

    $this->actingAs($solicitud->estudiante->usuario)->get(route('student.practices.show', $solicitud))
        ->assertDontSee('Próximos pasos');
});

test('el comando corre cada hora y dice cuántos envió', function () {
    $evento = collect(app(Schedule::class)->events())->first(fn ($evento) => str_contains($evento->command, 'sgp:recordatorios-rtm'));

    expect($evento)->not->toBeNull()
        ->and($evento->expression)->toBe('0 * * * *');

    aprobarConvalidacion();
    $this->artisan('sgp:recordatorios-rtm')->expectsOutput('No había recordatorios del RTM final por enviar.')->assertSuccessful();

    $this->travelTo(now()->setDate(2026, 10, 5)->setTime(8, 0));
    $this->artisan('sgp:recordatorios-rtm')->expectsOutput('Se envió 1 recordatorio del RTM final.')->assertSuccessful();
});
