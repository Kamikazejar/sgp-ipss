<?php

namespace App\Actions;

use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Solicitud;
use App\Notifications\RecordatorioRtmFinal;
use App\Support\AvisoSolicitud;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recordatorio del RTM final (HU-02 E2): a cada convalidación aprobada le llega, por la
 * plataforma y por correo, el aviso de subir su RTM final a EVA cuando empieza su
 * trimestre (PeriodoAcademico::recordatorioRtmDesde: el inicio, a las 08:00).
 *
 * Lo ejecuta cada hora el comando sgp:recordatorios-rtm (routes/console.php). La fecha no
 * se guarda al aprobar: se mira la que tenga el periodo en cada pasada, así que si alguien
 * cambia el inicio del trimestre en «Periodos», el recordatorio la sigue. Cada estudiante
 * lo recibe una sola vez (la fila 'recordatorio_rtm' de notificaciones), y no lo reciben las
 * aprobadas con el trimestre ya empezado, cuyo aviso de aprobación ya lo dijo
 * (Solicitud::esperaRecordatorioRtm). Tampoco se envía si el trimestre ya terminó.
 */
class EnviarRecordatoriosRtm
{
    /** @return int Cuántos recordatorios se enviaron. */
    public function __invoke(): int
    {
        $hoy = now()->toDateString();

        $porRecordar = Solicitud::conEstado(Estado::APROBADA)
            ->whereHas('modalidad', fn (Builder $modalidad) => $modalidad->whereIn('codigo', Modalidad::CONVALIDACIONES))
            ->whereHas('periodo', fn (Builder $periodo) => $periodo->whereDate('fecha_inicio', '<=', $hoy)->whereDate('fecha_fin', '>=', $hoy))
            ->whereDoesntHave('notificaciones', fn (Builder $aviso) => $aviso->where('tipo', Notificacion::TIPO_RECORDATORIO_RTM))
            ->with(['modalidad', 'periodo', 'ultimoHistorial.estado', 'estudiante.usuario'])
            ->orderBy('id')
            ->get()
            ->filter(fn (Solicitud $solicitud) => $solicitud->esperaRecordatorioRtm()
                && now()->gte($solicitud->periodo->recordatorioRtmDesde()));

        foreach ($porRecordar as $solicitud) {
            AvisoSolicitud::enviar(
                $solicitud->estudiante->usuario,
                new RecordatorioRtmFinal($solicitud),
                programadaPara: $solicitud->periodo->recordatorioRtmDesde(),
            );
        }

        return $porRecordar->count();
    }
}
