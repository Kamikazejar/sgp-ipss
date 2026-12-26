<?php

namespace App\Http\Controllers;

use App\Actions\ConformarEquipos;
use App\Models\GrupoTrabajo;
use App\Models\Solicitud;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * «Mi equipo» del Taller de Integración (HU-03 E2). El estudiante con la Clínica Tecnológica
 * aprobada crea un equipo o se une a uno con cupo de su carrera y periodo, y sale mientras
 * no esté confirmado, hasta el cierre de la inscripción (después lo ubica Coordinación).
 * Con una modalidad individual (convencional o convalidación) ve que cursa el Taller solo,
 * sin la opción de formar equipo (HU-01 E2, HU-02 E2).
 * Las reglas están en App\Actions\ConformarEquipos.
 */
class StudentTeamController extends Controller
{
    public function show(Request $request): View
    {
        $solicitud = $request->user()->estudiante->solicitudParaTaller();
        $grupo = $solicitud?->inscrito?->grupo?->load('integrantes.solicitud.estudiante.usuario');
        $vigente = $solicitud && ! $solicitud->periodo->terminado();
        $enPlazo = $vigente && $solicitud->periodo->equiposAbiertosAEstudiantes();
        $abiertos = collect();

        if ($solicitud?->modalidad->tallerEsGrupal() && ! $grupo && $enPlazo) {
            $abiertos = GrupoTrabajo::de($solicitud->periodo, $solicitud->estudiante->carrera_id)
                ->where('estado', GrupoTrabajo::EN_FORMACION)
                ->with('integrantes.solicitud.estudiante.usuario')
                ->enOrden()
                ->get()
                ->filter(fn (GrupoTrabajo $abierto) => $abierto->tieneCupo())
                ->values();
        }

        return view('equipos.estudiante', compact('solicitud', 'grupo', 'vigente', 'enPlazo', 'abiertos'));
    }

    public function store(Request $request, ConformarEquipos $equipos): RedirectResponse
    {
        $grupo = $equipos->crear($this->solicitud($request));

        return $this->volver("Creaste el {$grupo->nombre}. Avisa a tus compañeros de carrera para que se unan desde «Mi equipo».");
    }

    public function join(Request $request, GrupoTrabajo $grupo, ConformarEquipos $equipos): RedirectResponse
    {
        $equipos->unirse($this->solicitud($request), $grupo);

        return $this->volver("Te uniste al {$grupo->nombre}.");
    }

    public function leave(Request $request, ConformarEquipos $equipos): RedirectResponse
    {
        $grupo = $equipos->salir($this->solicitud($request));

        return $this->volver("Saliste del {$grupo->nombre}.");
    }

    private function solicitud(Request $request): Solicitud
    {
        return $request->user()->estudiante->solicitudParaTaller()
            ?? throw ValidationException::withMessages([
                ConformarEquipos::ERROR => 'Tu equipo se forma cuando tu solicitud de la Clínica Tecnológica esté aprobada.',
            ]);
    }

    private function volver(string $mensaje): RedirectResponse
    {
        return redirect()->route('student.team.show')->with('equipo_resultado', $mensaje);
    }
}
