<?php

namespace App\Notifications;

use App\Models\ConfiguracionInstitucional;
use App\Models\Notificacion;

/**
 * Recordatorio al estudiante de una convalidación aprobada: al empezar el trimestre debe
 * subir su RTM final a EVA, la otra plataforma institucional (HU-02 E2). Lo envía
 * App\Actions\EnviarRecordatoriosRtm, por la plataforma y por correo.
 */
class RecordatorioRtmFinal extends AvisoDeSolicitud
{
    public function asunto(): string
    {
        return "Sube tu RTM final a EVA (solicitud N.º {$this->solicitud->folio})";
    }

    /** La solicitud, donde está el recuadro «Próximos pasos» con el enlace a EVA. */
    public function enlace(): string
    {
        return route('student.practices.show', $this->solicitud->id);
    }

    public function tipoNotificacion(): string
    {
        return Notificacion::TIPO_RECORDATORIO_RTM;
    }

    protected function textoBoton(): string
    {
        return 'Ver mi solicitud';
    }

    protected function lineas(): array
    {
        $periodo = $this->solicitud->periodo;
        $inicio = $periodo->fecha_inicio;

        return [
            ($inicio->isToday()
                ? "Hoy empieza el trimestre {$periodo->nombre}."
                : "El trimestre {$periodo->nombre} empezó el {$inicio->format('d/m/Y')}.")
                ." Como tu práctica quedó convalidada (solicitud N.º {$this->solicitud->folio}), debes subir tu "
                .'Registro de Trabajo Mensual (RTM) final, firmado, '.SolicitudRevisada::enEva().'.',
            (string) ConfiguracionInstitucional::valor('eva_instrucciones'),
        ];
    }
}
