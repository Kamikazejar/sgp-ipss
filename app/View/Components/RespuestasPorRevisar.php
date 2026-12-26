<?php

namespace App\View\Components;

use App\Models\HistorialEstado;
use App\Models\Permiso;
use App\Models\Solicitud;
use Illuminate\Support\Collection;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Panel de gestión: solicitudes que el estudiante ya corrigió y nadie ha revisado
 * todavía. Lo ven todos los funcionarios a cargo de la carrera (no es un aviso
 * personal, como el correo a quien pidió la corrección). Cada una sale de la lista
 * cuando alguien pide otra corrección, aprueba o rechaza.
 *
 *   <x-respuestas-por-revisar />
 */
class RespuestasPorRevisar extends Component
{
    /** Cuántas se listan; el resto se ve en «Solicitudes recibidas». */
    public const MAXIMO = 10;

    /** @var Collection<int, Solicitud> */
    public Collection $solicitudes;

    public int $total = 0;

    public function __construct()
    {
        $usuario = auth()->user();

        if (! $usuario->tienePermiso(Permiso::SOLICITUDES_VER)) {
            $this->solicitudes = collect();

            return;
        }

        $consulta = Solicitud::aCargoDe($usuario)->conRespuestaPorRevisar();

        $this->total = (clone $consulta)->count();

        // Las que llevan más tiempo esperando, primero.
        $this->solicitudes = $consulta
            ->with(['estudiante.usuario', 'ultimoHistorial'])
            ->orderBy(HistorialEstado::selectRaw('max(id)')->whereColumn('historial_estados.solicitud_id', 'solicitudes.id'))
            ->limit(self::MAXIMO)
            ->get();
    }

    public function shouldRender(): bool
    {
        return $this->total > 0;
    }

    public function render(): View
    {
        return view('components.respuestas-por-revisar');
    }
}
