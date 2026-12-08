<?php

namespace App\Http\Controllers;

use App\Actions\ResponderCorreccion;
use App\Models\Notificacion;
use App\Models\Solicitud;
use App\Support\DescargaDocumento;
use App\Support\ReglasDocumento;
use App\Support\TextoEnriquecido;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Seguimiento del estudiante: sus solicitudes, el detalle, sus documentos y la
 * respuesta a las correcciones. Una solicitud ajena responde 404 (no se revela que existe).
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
        $solicitud = $this->solicitudesPropias($request)->conDetalle()->findOrFail($solicitud);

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
    public function comprobante(Request $request, int $solicitud): View
    {
        return view('practices.comprobante', [
            'solicitud' => $this->solicitudesPropias($request)->conDetalle()->findOrFail($solicitud),
        ]);
    }

    /** Carta de presentación con el seguro escolar (convencional aprobada), para imprimirla. */
    public function carta(Request $request, int $solicitud): Response
    {
        return DescargaDocumento::carta(
            $this->solicitudesPropias($request)->with('seguroEscolar.documento')->findOrFail($solicitud)
        );
    }

    /**
     * Respuesta a las correcciones (ver ResponderCorreccion): documentos corregidos,
     * un comentario, o ambos.
     */
    public function responder(Request $request, int $solicitud, ResponderCorreccion $responder): RedirectResponse
    {
        $solicitud = $this->solicitudesPropias($request)
            ->with(['modalidad.requisitos', 'ultimoHistorial.estado', 'estudiante.usuario'])
            ->findOrFail($solicitud);

        // Antes de validar los archivos: si ya no espera correcciones, no tiene sentido
        // pedirle que los corrija y los vuelva a elegir.
        ResponderCorreccion::exigirPendiente($solicitud->estado_actual);

        [$archivos, $comentario] = $this->validarRespuesta($request, $solicitud);

        $responder($solicitud, $request->user(), $archivos, $comentario);

        return redirect()->route('student.practices.show', $solicitud)
            ->with('practice_success', 'Respuesta enviada con éxito. Tu solicitud volvió a «En revisión».');
    }

    public function download(Request $request, int $solicitud, int $documento): StreamedResponse
    {
        $solicitud = $this->solicitudesPropias($request)->findOrFail($solicitud);

        return DescargaDocumento::responder($solicitud, $documento);
    }

    public function downloadAttachment(Request $request, int $solicitud, int $adjunto): StreamedResponse
    {
        $solicitud = $this->solicitudesPropias($request)->findOrFail($solicitud);

        return DescargaDocumento::adjunto($solicitud, $adjunto);
    }

    private function solicitudesPropias(Request $request): Builder
    {
        return Solicitud::where('estudiante_id', $request->user()->estudiante()->value('id'));
    }

    /**
     * Cada documento de la modalidad es opcional (sube solo los que corrige), con las mismas
     * reglas que en la inscripción; el comentario también. Pero algo tiene que enviar.
     *
     * @return array{0: array<string, UploadedFile>, 1: string}
     */
    private function validarRespuesta(Request $request, Solicitud $solicitud): array
    {
        $requisitos = $solicitud->modalidad->requisitos;

        $reglas = [
            'comentario' => ['nullable', 'string', 'max:'.TextoEnriquecido::LARGO_MAXIMO],
            'documentos' => ['nullable', 'array'],
        ];

        $mensajes = [
            'comentario.string' => 'El comentario no es válido.',
            'comentario.max' => 'El comentario es demasiado largo. Acórtalo e inténtalo de nuevo.',
            'documentos.array' => 'Los documentos no son válidos. Vuelve a elegirlos.',
        ];

        $atributos = [];

        foreach ($requisitos as $tipo) {
            $campo = 'documentos.'.$tipo->codigo;
            $reglas[$campo] = ReglasDocumento::reglas($tipo, 'nullable');
            $mensajes += ReglasDocumento::mensajes($tipo, $campo);
            $atributos[$campo] = ReglasDocumento::atributo($tipo);
        }

        $request->validate($reglas, $mensajes, $atributos);

        $archivos = array_filter(
            Arr::only((array) $request->file('documentos', []), $requisitos->pluck('codigo')->all()),
            fn ($archivo) => $archivo instanceof UploadedFile,
        );

        $comentario = TextoEnriquecido::limpiar($request->input('comentario'));

        if ($archivos === [] && $comentario === '') {
            throw ValidationException::withMessages(['respuesta' => ResponderCorreccion::MENSAJE_VACIA]);
        }

        return [$archivos, $comentario];
    }
}
