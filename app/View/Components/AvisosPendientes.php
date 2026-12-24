<?php

namespace App\View\Components;

use App\Models\Notificacion;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Avisos de la plataforma que el usuario todavía no ve: cambios de estado de sus
 * solicitudes (RF_12), mensajes de observación y el recordatorio del RTM final. Un aviso
 * deja de mostrarse cuando el estudiante abre la solicitud (PracticeTrackingController@show).
 *
 * De cada solicitud se muestra solo el aviso de su último cambio de estado: si cambió dos
 * veces antes de que el estudiante entrara (por ejemplo, «En revisión» y luego «Aprobada»),
 * el aviso anterior ya no dice en qué estado está. Los correos salen igual en cada cambio.
 *
 *   <x-avisos-pendientes />
 */
class AvisosPendientes extends Component
{
    /** Avisos que dicen en qué estado quedó una solicitud. */
    private const DE_ESTADO = [Notificacion::TIPO_CAMBIO_ESTADO, Notificacion::TIPO_OBSERVACION];

    /** @var Collection<int, Notificacion> */
    public Collection $avisos;

    public function __construct()
    {
        $this->avisos = Notificacion::pendientesDe(auth()->user())
            ->latest('id')
            ->get()
            ->unique(fn (Notificacion $aviso) => in_array($aviso->tipo, self::DE_ESTADO, true)
                ? 'estado-'.$aviso->solicitud_id
                : 'aviso-'.$aviso->id)
            ->values();
    }

    public function shouldRender(): bool
    {
        return $this->avisos->isNotEmpty();
    }

    public function render(): View
    {
        return view('components.avisos-pendientes');
    }
}
