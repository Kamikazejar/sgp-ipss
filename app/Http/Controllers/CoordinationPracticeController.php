<?php

namespace App\Http\Controllers;

use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Solicitud;
use App\Support\DescargaDocumento;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Revisión de solicitudes por coordinación. Cada coordinador ve solo las solicitudes
 * de estudiantes de las carreras que tiene a cargo (responsables_carrera).
 */
class CoordinationPracticeController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'modalidad' => ['nullable', 'string', Rule::exists('modalidades', 'codigo')],
            'estado' => ['nullable', 'string', Rule::exists('estados', 'codigo')],
        ], [
            'modalidad.exists' => 'La modalidad seleccionada no es válida.',
            'estado.exists' => 'El estado seleccionado no es válido.',
        ]);

        $consulta = $this->solicitudesACargo($request)
            ->with(['estudiante.usuario', 'estudiante.carrera', 'modalidad', 'periodo', 'ultimoHistorial.estado']);

        if (! empty($filtros['modalidad'])) {
            $consulta->whereHas('modalidad', fn (Builder $modalidad) => $modalidad->where('codigo', $filtros['modalidad']));
        }

        if (! empty($filtros['estado'])) {
            $consulta->conEstado($filtros['estado']);
        }

        return view('coordination.applications.index', [
            'solicitudes' => $consulta->latest('id')->paginate(15)->withQueryString(),
            'modalidades' => Modalidad::orderBy('id')->get(),
            'estados' => Estado::orderBy('orden')->orderBy('id')->get(),
            'filtros' => $filtros,
        ]);
    }

    public function show(Request $request, int $solicitud): View
    {
        return view('practices.show', [
            'solicitud' => $this->solicitudesACargo($request)->conDetalle()->findOrFail($solicitud),
            'modoRevision' => true,
        ]);
    }

    public function download(Request $request, int $solicitud, int $documento): StreamedResponse
    {
        $solicitud = $this->solicitudesACargo($request)->findOrFail($solicitud);

        return DescargaDocumento::responder($solicitud, $documento);
    }

    private function solicitudesACargo(Request $request): Builder
    {
        $carreras = $request->user()->carrerasACargo()->pluck('carreras.id');

        return Solicitud::query()->deCarreras($carreras);
    }
}
