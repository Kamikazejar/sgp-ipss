<?php

namespace App\Support;

use App\Models\Notificacion;
use App\Models\Usuario;
use App\Notifications\AvisoDeSolicitud;
use Carbon\CarbonInterface;
use Throwable;

/**
 * Envía un aviso sobre una solicitud y deja constancia en la tabla notificaciones:
 *
 * - Plataforma (opcional): el aviso aparece en el panel del destinatario hasta que abre
 *   la solicitud. Se usa con el estudiante.
 * - Correo: se registra si llegó al servidor de correo o falló. Un correo que falla no
 *   deshace el cambio de estado: se informa en pantalla y el aviso de la plataforma queda.
 *
 * Un aviso que se envía en una fecha fijada (el recordatorio del RTM final) anota esa fecha
 * en programada_para.
 */
final class AvisoSolicitud
{
    /** @return bool Si el correo salió. */
    public static function enviar(Usuario $destinatario, AvisoDeSolicitud $aviso, bool $enPanel = true, ?CarbonInterface $programadaPara = null): bool
    {
        $datos = [
            'usuario_id' => $destinatario->id,
            'solicitud_id' => $aviso->solicitud->id,
            'tipo' => $aviso->tipoNotificacion(),
            'asunto' => mb_substr($aviso->asunto(), 0, 255),
            'mensaje' => $aviso->mensaje(),
            'programada_para' => $programadaPara,
        ];

        if ($enPanel) {
            Notificacion::create($datos + [
                'canal' => Notificacion::CANAL_PLATAFORMA,
                'estado_envio' => Notificacion::ENVIO_ENVIADO,
                'enviada_en' => now(),
            ]);
        }

        $correo = Notificacion::create($datos + [
            'canal' => Notificacion::CANAL_CORREO,
            'estado_envio' => Notificacion::ENVIO_PENDIENTE,
        ]);

        try {
            $destinatario->notifyNow($aviso);
        } catch (Throwable $error) {
            report($error);
            $correo->update(['estado_envio' => Notificacion::ENVIO_ERROR]);

            return false;
        }

        $correo->update(['estado_envio' => Notificacion::ENVIO_ENVIADO, 'enviada_en' => now()]);

        return true;
    }
}
