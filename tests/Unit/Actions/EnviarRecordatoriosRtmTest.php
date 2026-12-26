<?php

use App\Actions\EnviarRecordatoriosRtm;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Notifications\RecordatorioRtmFinal;
use Illuminate\Support\Facades\Notification;

/*
| Recordatorio de subir el RTM final a EVA (app/Actions/EnviarRecordatoriosRtm; HU-02 E2): a las
| convalidaciones aprobadas antes de que empiece su trimestre (el T3-2026 empieza el 05-10-2026),
| desde las 08:00 de ese día, una sola vez.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Notification::fake();
    $this->enviar = app(EnviarRecordatoriosRtm::class);
});

function elDia(int $mes, int $dia, int $hora, int $minuto = 0): void
{
    test()->travelTo(now()->setDate(2026, $mes, $dia)->setTime($hora, $minuto));
}

test('a una convalidación aprobada antes del trimestre le llega el recordatorio desde las 08:00 del primer día, una sola vez', function () {
    elDia(9, 20, 10);
    $experiencia = crearSolicitud(crearEstudiante(), Modalidad::EXPERIENCIA, Estado::APROBADA);
    $emprendimiento = crearSolicitud(crearEstudiante(), Modalidad::EMPRENDIMIENTO, Estado::APROBADA);

    elDia(10, 5, 7, 59);
    $antesDeLasOcho = ($this->enviar)();

    elDia(10, 5, 8, 30);
    $enviados = ($this->enviar)();
    $otraPasada = ($this->enviar)();

    expect([$antesDeLasOcho, $enviados, $otraPasada])->toBe([0, 2, 0])
        ->and(Notificacion::where('tipo', Notificacion::TIPO_RECORDATORIO_RTM)->where('solicitud_id', $experiencia->id)->orderBy('canal')->pluck('canal')->all())
        ->toBe([Notificacion::CANAL_CORREO, Notificacion::CANAL_PLATAFORMA])
        ->and(Notificacion::where('tipo', Notificacion::TIPO_RECORDATORIO_RTM)->first()->programada_para->format('Y-m-d H:i'))
        ->toBe('2026-10-05 08:00');

    Notification::assertSentTo($experiencia->estudiante->usuario, RecordatorioRtmFinal::class);
    Notification::assertSentTo($emprendimiento->estudiante->usuario, RecordatorioRtmFinal::class);
});

test('no lo reciben las que no son convalidaciones aprobadas antes del trimestre', function () {
    elDia(9, 20, 10);
    crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::APROBADA);
    crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::APROBADA);
    crearSolicitud(crearEstudiante(), Modalidad::EXPERIENCIA, Estado::EN_REVISION);

    // Aprobada con el trimestre ya empezado: el aviso de aprobación ya lo dijo.
    elDia(10, 6, 9);
    crearSolicitud(crearEstudiante(), Modalidad::EXPERIENCIA, Estado::APROBADA);

    elDia(10, 6, 10);

    expect(($this->enviar)())->toBe(0);

    Notification::assertNothingSent();
});

test('terminado el trimestre ya no se envía', function () {
    elDia(9, 20, 10);
    crearSolicitud(crearEstudiante(), Modalidad::EXPERIENCIA, Estado::APROBADA);

    elDia(12, 21, 9);

    expect(($this->enviar)())->toBe(0);
});
