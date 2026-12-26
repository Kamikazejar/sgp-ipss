<?php

namespace App\Http\Controllers;

use App\Actions\CambiarEstadoSolicitud;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Solicitud;
use App\Support\DescargaDocumento;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Revisión de solicitudes por los funcionarios con el permiso solicitudes.ver
 * (por defecto, director y coordinador; ver routes/web.php). Cada uno ve solo las
 * solicitudes de estudiantes de las carreras que tiene a cargo (responsables_carrera).
 * El administrador (soporte) ve las de todas las carreras.
 */
class PracticeReviewController extends Controller
{
    /** Opción del filtro «Modalidad»: solo las inscritas de oficio desde la lista del Taller (HU-05). */
    public const FILTRO_DE_OFICIO = 'de_oficio';

    public function index(Request $request): View
    {
        $modalidades = Modalidad::orderBy('id')->get();

        // Un filtro no válido (p. ej. un enlace antiguo) se ignora y se avisa en la lista,
        // en vez de devolver a la página anterior sin explicación.
        $validador = Validator::make($request->only(['buscar', 'modalidad', 'estado']), [
            'buscar' => ['nullable', 'string', 'max:100'],
            'modalidad' => ['nullable', 'string', Rule::in($modalidades->pluck('codigo')->push(self::FILTRO_DE_OFICIO))],
            'estado' => ['nullable', 'string', Rule::exists('estados', 'codigo')],
        ], [
            'buscar.max' => 'La búsqueda no puede superar 100 caracteres.',
            'modalidad.in' => 'La modalidad seleccionada no es válida.',
            'estado.exists' => 'El estado seleccionado no es válido.',
        ]);

        $filtros = $validador->valid();

        $consulta = Solicitud::aCargoDe($request->user())
            ->with(['estudiante.usuario', 'estudiante.carrera', 'modalidad', 'periodo', 'ultimoHistorial.estado', 'primerHistorial.estado']);

        if (filled($filtros['buscar'] ?? null)) {
            $this->buscar($consulta, $filtros['buscar']);
        }

        if (($filtros['modalidad'] ?? null) === self::FILTRO_DE_OFICIO) {
            $consulta->deOficio();
        } elseif (! empty($filtros['modalidad'])) {
            $consulta->whereHas('modalidad', fn (Builder $modalidad) => $modalidad->where('codigo', $filtros['modalidad']));
        }

        if (! empty($filtros['estado'])) {
            $consulta->conEstado($filtros['estado']);
        }

        return view('practices.review-index', [
            'solicitudes' => $consulta->latest('id')->paginate(15)->withQueryString(),
            'modalidades' => $modalidades,
            'filtroDeOficio' => self::FILTRO_DE_OFICIO,
            'estados' => Estado::orderBy('orden')->orderBy('id')->get(),
            'filtros' => $filtros,
            'erroresFiltros' => $validador->errors()->all(),
        ]);
    }

    public function show(Request $request, int $solicitud): View
    {
        $solicitud = Solicitud::aCargoDe($request->user())->conDetalle()->findOrFail($solicitud);

        return view('practices.show', [
            'solicitud' => $solicitud,
            'modoRevision' => true,
            'acciones' => CambiarEstadoSolicitud::disponibles($solicitud, $request->user()),
        ]);
    }

    public function download(Request $request, int $solicitud, int $documento): StreamedResponse
    {
        $solicitud = Solicitud::aCargoDe($request->user())->findOrFail($solicitud);

        return DescargaDocumento::responder($solicitud, $documento);
    }

    public function downloadAttachment(Request $request, int $solicitud, int $adjunto): StreamedResponse
    {
        $solicitud = Solicitud::aCargoDe($request->user())->findOrFail($solicitud);

        return DescargaDocumento::adjunto($solicitud, $adjunto);
    }

    /** Carta de presentación con el seguro escolar (convencional aprobada), para imprimirla. */
    public function letter(Request $request, int $solicitud): Response
    {
        return DescargaDocumento::carta(
            Solicitud::aCargoDe($request->user())->with('seguroEscolar.documento')->findOrFail($solicitud)
        );
    }

    /**
     * Un solo campo para el N.º de solicitud (2026-T3-00004, o solo 4), el RUT
     * (con o sin puntos) o el nombre del estudiante (todas las palabras deben estar).
     */
    private function buscar(Builder $consulta, string $termino): void
    {
        // % y _ son comodines de LIKE: no aportan en folios, RUT ni nombres.
        $termino = trim(str_replace(['%', '_', '\\'], '', $termino));

        if ($termino === '') {
            return;
        }

        $rut = strtoupper(preg_replace('/[.\s]/', '', $termino));
        $palabras = preg_split('/\s+/', $termino);

        $consulta->where(function (Builder $consulta) use ($termino, $rut, $palabras) {
            $consulta->where('folio', 'like', '%'.strtoupper($termino).'%');

            if (ctype_digit($termino)) {
                $consulta->orWhere('solicitudes.id', (int) $termino);
            }

            if (preg_match('/^[0-9][0-9-]*K?$/', $rut)) {
                $consulta->orWhereHas('estudiante', fn (Builder $estudiante) => $estudiante->where('rut', 'like', '%'.$rut.'%'));
            }

            $consulta->orWhereHas('estudiante.usuario', function (Builder $usuario) use ($palabras) {
                foreach ($palabras as $palabra) {
                    $usuario->where(function (Builder $nombre) use ($palabra) {
                        $nombre->where('nombre', 'like', '%'.$palabra.'%')
                            ->orWhere('apellido_paterno', 'like', '%'.$palabra.'%')
                            ->orWhere('apellido_materno', 'like', '%'.$palabra.'%');
                    });
                }
            });
        });
    }
}
