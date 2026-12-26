<?php

namespace App\Http\Controllers;

use App\Actions\ResponderCorreccion;
use App\Http\Requests\RespondSolicitudRequest;
use App\Models\Notificacion;
use App\Models\Solicitud;
use App\Support\DescargaDocumento;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Seguimiento del estudiante: sus solicitudes, el detalle, sus documentos y la
 * respuesta a las correcciones. Una solicitud ajena responde 404 (no se revela que existe).
 */
class PracticeTrackingController extends Controller
{
    public function index(Request $request): View
    {
        $solicitudes = Solicitud::propiasDe($request->user())
            ->with(['modalidad', 'periodo', 'ultimoHistorial.estado'])
            ->latest('id')
            ->paginate(15);

        return view('practices.index', [
            'solicitudes' => $solicitudes,
        ]);
    }

    public function show(Request $request, int $solicitud): View
    {
        $solicitud = Solicitud::propiasDe($request->user())->conDetalle()->findOrFail($solicitud);

        // Al abrir la solicitud, sus avisos del panel quedan vistos.
        Notificacion::pendientesDe($request->user())
            ->where('solicitud_id', $solicitud->id)
            ->update(['leida_en' => now()]);

        return view('practices.show', [
            'solicitud' => $solicitud,
            'modoRevision' => false,
        ]);
    }

    /**
     * Comprobante de inscripción (HU-01): constancia de recepción con el requisito de horas.
     * Solo de sus propias solicitudes; la de otro estudiante responde 404.
     */
    public function receipt(Request $request, int $solicitud): View
    {
        return view('practices.comprobante', [
            'solicitud' => Solicitud::propiasDe($request->user())->conDetalle()->findOrFail($solicitud),
        ]);
    }

    /** Carta de presentación con el seguro escolar (convencional aprobada), para imprimirla. */
    public function letter(Request $request, int $solicitud): Response
    {
        return DescargaDocumento::carta(
            Solicitud::propiasDe($request->user())->with('seguroEscolar.documento')->findOrFail($solicitud)
        );
    }

    /**
     * Respuesta a las correcciones (ver ResponderCorreccion): documentos corregidos,
     * un comentario, o ambos. RespondSolicitudRequest busca la solicitud y la valida.
     */
    public function respond(RespondSolicitudRequest $request, ResponderCorreccion $responder): RedirectResponse
    {
        $solicitud = $request->solicitud();

        $responder($solicitud, $request->user(), $request->archivos(), $request->comentario());

        return redirect()->route('student.practices.show', $solicitud)
            ->with('practice_success', 'Respuesta enviada con éxito. Tu solicitud volvió a «En revisión».');
    }

    public function download(Request $request, int $solicitud, int $documento): StreamedResponse
    {
        $solicitud = Solicitud::propiasDe($request->user())->findOrFail($solicitud);

        return DescargaDocumento::responder($solicitud, $documento);
    }

    public function downloadAttachment(Request $request, int $solicitud, int $adjunto): StreamedResponse
    {
        $solicitud = Solicitud::propiasDe($request->user())->findOrFail($solicitud);

        return DescargaDocumento::adjunto($solicitud, $adjunto);
    }
}
