<?php

namespace App\Http\Controllers;

use App\Models\Solicitud;
use App\Support\DescargaDocumento;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Seguimiento del estudiante: sus solicitudes, el detalle y sus documentos.
 * Una solicitud ajena responde 404 (no se revela que existe).
 */
class PracticeTrackingController extends Controller
{
    public function index(Request $request): View
    {
        $solicitudes = $this->solicitudesPropias($request)
            ->with(['modalidad', 'periodo', 'ultimoHistorial.estado'])
            ->latest('id')
            ->paginate(15);

        return view('practices.index', [
            'solicitudes' => $solicitudes,
        ]);
    }

    public function show(Request $request, int $solicitud): View
    {
        return view('practices.show', [
            'solicitud' => $this->solicitudesPropias($request)->conDetalle()->findOrFail($solicitud),
            'modoRevision' => false,
        ]);
    }

    public function download(Request $request, int $solicitud, int $documento): StreamedResponse
    {
        $solicitud = $this->solicitudesPropias($request)->findOrFail($solicitud);

        return DescargaDocumento::responder($solicitud, $documento);
    }

    private function solicitudesPropias(Request $request): Builder
    {
        return Solicitud::where('estudiante_id', $request->user()->estudiante()->value('id'));
    }
}
