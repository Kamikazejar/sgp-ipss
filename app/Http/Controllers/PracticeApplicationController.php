<?php

namespace App\Http\Controllers;

use App\Actions\RegistrarSolicitud;
use App\Http\Requests\StoreSolicitudRequest;
use App\Models\Modalidad;
use App\Models\PeriodoAcademico;
use App\Models\Region;
use App\Models\Solicitud;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Inscripción de práctica del estudiante: elegir modalidad, completar el formulario
 * de esa modalidad y enviarlo.
 */
class PracticeApplicationController extends Controller
{
    public function create(Request $request): View
    {
        $estudiante = $request->user()->estudiante()->with(['usuario', 'carrera', 'comuna'])->firstOrFail();
        $modalidades = Modalidad::activas()->orderBy('id')->get();

        $validado = $request->validate([
            'modalidad' => ['nullable', 'string', Rule::in($modalidades->pluck('codigo'))],
        ], [
            'modalidad.in' => 'La modalidad seleccionada no es válida.',
        ]);

        $periodo = PeriodoAcademico::conInscripcionAbiertaHoy();

        $solicitudVigente = $periodo ? Solicitud::bloqueanteDe($estudiante, $periodo) : null;

        $seleccionada = $modalidades->firstWhere('codigo', $validado['modalidad'] ?? null)?->load('requisitos');

        return view('practices.select-modality', [
            'estudiante' => $estudiante,
            'periodo' => $periodo,
            'modalidades' => $modalidades,
            'seleccionada' => $seleccionada,
            'solicitudVigente' => $solicitudVigente,
            'regiones' => $seleccionada
                ? Region::with(['comunas' => fn ($query) => $query->orderBy('nombre')])->orderBy('id')->get()
                : collect(),
        ]);
    }

    public function store(StoreSolicitudRequest $request, Modalidad $modalidad, RegistrarSolicitud $registrar): RedirectResponse
    {
        $solicitud = $registrar(
            $request->estudiante(),
            $modalidad,
            $request->periodo(),
            $request->safe()->except('documentos'),
            $request->file('documentos', []),
        );

        return redirect()
            ->route('student.practices.show', $solicitud)
            ->with('practice_success', 'Solicitud N.º '.$solicitud->folio.' enviada correctamente. Estado: Pendiente de validación.');
    }
}
