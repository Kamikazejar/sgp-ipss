<?php

namespace App\Notifications;

use App\Models\ConfiguracionInstitucional;
use App\Models\Notificacion;
use App\Models\Solicitud;

/**
 * Aviso al estudiante cuando un revisor pide correcciones, aprueba o rechaza su
 * solicitud. El mensaje del revisor (con su formato y sus archivos adjuntos) se lee
 * en la plataforma: el aviso solo dice que hay un mensaje y lleva a la solicitud.
 * El mismo texto se muestra en el panel del estudiante (AvisoSolicitud).
 */
class SolicitudRevisada extends AvisoDeSolicitud
{
    public const CORRECCION = 'correccion';

    public const APROBADA = 'aprobada';

    public const RECHAZADA = 'rechazada';

    public function __construct(
        Solicitud $solicitud,
        public readonly string $tipo,
        public readonly int $adjuntos = 0,
    ) {
        parent::__construct($solicitud);
    }

    public function asunto(): string
    {
        $folio = $this->solicitud->folio;

        return match ($this->tipo) {
            self::CORRECCION => "Tienes un mensaje de observación sobre tu solicitud N.º {$folio}",
            self::APROBADA => "Tu solicitud N.º {$folio} fue aprobada",
            self::RECHAZADA => "Tu solicitud N.º {$folio} fue rechazada",
        };
    }

    /** La solicitud del estudiante; con mensaje, directo a las observaciones. */
    public function enlace(): string
    {
        $ruta = route('student.practices.show', $this->solicitud->id);

        return $this->tipo === self::APROBADA ? $ruta : $ruta.'#observaciones';
    }

    public function tipoNotificacion(): string
    {
        return $this->tipo === self::APROBADA ? Notificacion::TIPO_CAMBIO_ESTADO : Notificacion::TIPO_OBSERVACION;
    }

    protected function textoBoton(): string
    {
        return $this->tipo === self::APROBADA ? 'Ver mi solicitud' : 'Ver el mensaje';
    }

    protected function lineas(): array
    {
        $folio = $this->solicitud->folio;

        return match ($this->tipo) {
            self::CORRECCION => [
                "Tienes un mensaje de observación en la plataforma referente a tu solicitud de práctica N.º {$folio}. "
                    .'La solicitud quedó «Pendiente de estudiante»: ingresa para ver qué debes corregir.',
                $this->notaAdjuntos(),
            ],
            self::APROBADA => [
                "Tu solicitud de práctica N.º {$folio} fue aprobada.",
                $this->notaCarta(),
                ...$this->notaConvalidacion(),
                $this->notaEquipo(),
            ],
            self::RECHAZADA => [
                "Tu solicitud de práctica N.º {$folio} fue rechazada. "
                    .'Tienes un mensaje de observación en la plataforma con el motivo del rechazo.',
                $this->notaAdjuntos(),
                'Puedes inscribir una nueva solicitud mientras el periodo de inscripción esté abierto.',
            ],
        };
    }

    /** Convencional aprobada: su carta con el seguro escolar ya se puede imprimir. */
    private function notaCarta(): string
    {
        $carta = $this->solicitud->seguroEscolar;

        if (! $carta) {
            return '';
        }

        $centro = $this->solicitud->centroPractica?->razon_social ?? 'tu centro de práctica';

        return "Ya está disponible tu carta de presentación N.º {$carta->numero_carta}, que deja constancia de que tu "
            ."práctica está cubierta por el seguro escolar. Ingresa a tu solicitud para imprimirla y entregarla en {$centro}.";
    }

    /**
     * Convalidación aprobada (HU-02 E2, HU-04 E2): no requiere seguro escolar, las instrucciones
     * de EVA (Configuración institucional) y desde cuándo sube el RTM final. Si el trimestre aún
     * no empieza, ese día le llega un recordatorio (App\Actions\EnviarRecordatoriosRtm); si ya
     * empezó, este aviso es el recordatorio.
     *
     * @return list<string>
     */
    private function notaConvalidacion(): array
    {
        if (! $this->solicitud->modalidad->esConvalidacion()) {
            return [];
        }

        $periodo = $this->solicitud->periodo;
        $inicio = $periodo->fecha_inicio->format('d/m/Y');
        $rtm = 'tu Registro de Trabajo Mensual (RTM) final, firmado, '.self::enEva();

        return [
            'Tu práctica quedó convalidada: no requiere seguro escolar.',
            (string) ConfiguracionInstitucional::valor('eva_instrucciones'),
            now()->lt($periodo->recordatorioRtmDesde())
                ? "El trimestre {$periodo->nombre} empieza el {$inicio}: desde ese día debes subir {$rtm}. Ese día te enviaremos un recordatorio."
                : "El trimestre {$periodo->nombre} ya empezó (el {$inicio}): sube cuanto antes {$rtm}.",
        ];
    }

    /**
     * Clínica aprobada (HU-03 E2): el próximo paso es formar su equipo del Taller de Integración
     * en «Mi equipo», hasta el cierre de la inscripción; después lo ubica Coordinación.
     */
    private function notaEquipo(): string
    {
        if (! $this->solicitud->modalidad->tallerEsGrupal()) {
            return '';
        }

        $periodo = $this->solicitud->periodo;

        if (! $periodo->equiposAbiertosAEstudiantes()) {
            return 'La inscripción ya cerró: Coordinación te ubicará en un equipo para cursar el Taller de Integración. '
                .'Lo verás en «Mi equipo», en la plataforma.';
        }

        return 'Próximo paso: ingresa a «Mi equipo» en la plataforma y crea un equipo o únete a uno de tu carrera para '
            .'cursar el Taller de Integración, '.($periodo->plazoDeEquipos() ?? 'mientras la inscripción esté abierta')
            .'. Si no lo haces, Coordinación te ubicará en uno.';
    }

    /** «en EVA», con la dirección si está configurada. */
    public static function enEva(): string
    {
        $direccion = ConfiguracionInstitucional::valor('eva_url');

        return $direccion ? "en EVA ({$direccion})" : 'en EVA';
    }

    /** Los archivos no van en el correo (pueden sumar 50 MB): se descargan en la plataforma. */
    private function notaAdjuntos(): string
    {
        return match (true) {
            $this->adjuntos === 1 => 'El mensaje incluye 1 archivo adjunto, que puedes descargar desde la plataforma.',
            $this->adjuntos > 1 => "El mensaje incluye {$this->adjuntos} archivos adjuntos, que puedes descargar desde la plataforma.",
            default => '',
        };
    }
}
