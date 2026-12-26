<?php

use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Solicitud;
use App\Notifications\AvisoDeSolicitud;
use App\Support\AvisoSolicitud;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;

/*
| Envío de un aviso sobre una solicitud y su constancia en la tabla notificaciones
| (app/Support/AvisoSolicitud; RF_12): un correo que falla no deshace nada y queda anotado.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    $this->solicitud = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    $this->destinatario = $this->solicitud->estudiante->usuario;
});

/** Un aviso cualquiera sobre la solicitud, con el asunto que se pida. */
function avisoDePrueba(Solicitud $solicitud, string $asunto = 'Tu solicitud cambió de estado'): AvisoDeSolicitud
{
    return new class($solicitud, $asunto) extends AvisoDeSolicitud
    {
        public function __construct(Solicitud $solicitud, private readonly string $textoDelAsunto)
        {
            parent::__construct($solicitud);
        }

        public function asunto(): string
        {
            return $this->textoDelAsunto;
        }

        public function enlace(): string
        {
            return 'http://localhost/solicitudes/'.$this->solicitud->id;
        }

        public function tipoNotificacion(): string
        {
            return Notificacion::TIPO_CAMBIO_ESTADO;
        }

        protected function textoBoton(): string
        {
            return 'Ver la solicitud';
        }

        protected function lineas(): array
        {
            return ['Primer párrafo.', '', 'Segundo párrafo.'];
        }
    };
}

test('deja el aviso en el panel y anota que el correo salió', function () {
    Notification::fake();
    $aviso = avisoDePrueba($this->solicitud);

    expect(AvisoSolicitud::enviar($this->destinatario, $aviso))->toBeTrue();

    $avisos = Notificacion::orderBy('id')->get();

    expect($avisos->pluck('canal')->all())->toBe([Notificacion::CANAL_PLATAFORMA, Notificacion::CANAL_CORREO])
        ->and($avisos->pluck('estado_envio')->unique()->all())->toBe([Notificacion::ENVIO_ENVIADO])
        ->and($avisos->every(fn (Notificacion $registro) => $registro->usuario_id === $this->destinatario->id
            && $registro->solicitud_id === $this->solicitud->id
            && $registro->tipo === Notificacion::TIPO_CAMBIO_ESTADO
            && $registro->asunto === 'Tu solicitud cambió de estado'
            && $registro->mensaje === "Primer párrafo.\n\nSegundo párrafo."
            && $registro->enviada_en->format('Y-m-d H:i') === '2026-10-15 10:00'
            && $registro->programada_para === null))->toBeTrue();

    Notification::assertSentTo($this->destinatario, $aviso::class);
});

test('sin el panel solo anota el correo, con la fecha en que estaba programado', function () {
    Notification::fake();

    AvisoSolicitud::enviar($this->destinatario, avisoDePrueba($this->solicitud), enPanel: false, programadaPara: now()->setTime(8, 0));

    expect(Notificacion::sole()->canal)->toBe(Notificacion::CANAL_CORREO)
        ->and(Notificacion::sole()->programada_para->format('Y-m-d H:i'))->toBe('2026-10-15 08:00');
});

test('el asunto se guarda cortado a 255 caracteres, lo que cabe en la columna', function () {
    Notification::fake();

    AvisoSolicitud::enviar($this->destinatario, avisoDePrueba($this->solicitud, str_repeat('ñ', 300)));

    expect(Notificacion::pluck('asunto')->map(fn (string $asunto) => mb_strlen($asunto))->all())->toBe([255, 255]);
});

test('si el correo falla, el aviso del panel queda, el correo se anota con error y la falla se informa', function () {
    Exceptions::fake();
    config(['mail.default' => 'no-existe']);

    expect(AvisoSolicitud::enviar($this->destinatario, avisoDePrueba($this->solicitud)))->toBeFalse()
        ->and(Notificacion::where('canal', Notificacion::CANAL_PLATAFORMA)->sole()->estado_envio)->toBe(Notificacion::ENVIO_ENVIADO)
        ->and(Notificacion::where('canal', Notificacion::CANAL_CORREO)->sole()->only(['estado_envio', 'enviada_en']))
        ->toBe(['estado_envio' => Notificacion::ENVIO_ERROR, 'enviada_en' => null]);

    Exceptions::assertReported(InvalidArgumentException::class);
});
