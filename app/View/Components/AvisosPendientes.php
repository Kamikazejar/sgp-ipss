<?php

namespace App\View\Components;

use App\Models\Notificacion;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Avisos de la plataforma que el usuario todavía no ve (mensajes de observación,
 * aprobación o rechazo de sus solicitudes). Un aviso deja de mostrarse cuando el
 * estudiante abre la solicitud (PracticeTrackingController@show).
 *
 *   <x-avisos-pendientes />
 */
class AvisosPendientes extends Component
{
    /** @var Collection<int, Notificacion> */
    public Collection $avisos;

    public function __construct()
    {
        $this->avisos = Notificacion::pendientesDe(auth()->user())->latest('id')->get();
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
