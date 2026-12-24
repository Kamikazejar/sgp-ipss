<?php

namespace App\Http\Controllers;

use App\Actions\CambiarEstadoSolicitud;
use App\Actions\EmitirCartaPresentacion;
use App\Models\AdjuntoObservacion;
use App\Models\Solicitud;
use App\Support\TextoEnriquecido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Botones del recuadro "Estado" en la solicitud (ver CambiarEstadoSolicitud).
 * Cada funcionario solo actúa sobre solicitudes de sus carreras; las demás dan 404,
 * igual que al verlas.
 *
 * Las ventanas de corrección y de rechazo tienen cada una su campo de archivos
 * (adjuntos y adjuntos_rechazo): así, si hay errores, se vuelve a abrir la ventana
 * que corresponde.
 */
class PracticeStatusController extends Controller
{
    public function __construct(private CambiarEstadoSolicitud $cambiarEstado) {}

    public function tomar(Request $request, int $solicitud): RedirectResponse
    {
        $solicitud = $this->buscar($request, $solicitud);

        $avisado = ($this->cambiarEstado)($solicitud, $request->user(), CambiarEstadoSolicitud::TOMAR);

        return $this->volver($solicitud)->with('practice_success', 'La solicitud quedó «En revisión». '.($avisado
            ? 'Se avisó al estudiante en la plataforma y por correo.'
            : 'No se pudo enviar el correo al estudiante: verá el aviso en su panel al ingresar.'));
    }

    public function corregir(Request $request, int $solicitud): RedirectResponse
    {
        $solicitud = $this->buscar($request, $solicitud);
        $comentario = $this->textoConAdjuntos($request, 'comentario', 'adjuntos');

        $avisado = ($this->cambiarEstado)(
            $solicitud,
            $request->user(),
            CambiarEstadoSolicitud::CORREGIR,
            $comentario,
            $this->archivos($request, 'adjuntos'),
        );

        return $this->volver($solicitud)->with('revision_resultado', [
            'titulo' => 'Enviado con éxito',
            'mensaje' => 'La solicitud quedó «Pendiente de estudiante».',
            'avisado' => $avisado,
        ]);
    }

    public function aprobar(Request $request, int $solicitud): RedirectResponse
    {
        $solicitud = $this->buscar($request, $solicitud);

        // La convencional emite su carta al aprobar, y la carta ya no cambia: quien aprueba
        // declara que revisó los datos del estudiante y escribe el área de la práctica.
        $area = $solicitud->modalidad->requiere_seguro ? $this->validarCarta($request) : null;

        $avisado = ($this->cambiarEstado)($solicitud, $request->user(), CambiarEstadoSolicitud::APROBAR, areaCarta: $area);
        $carta = $solicitud->seguroEscolar;

        return $this->volver($solicitud)->with('revision_resultado', [
            'titulo' => 'Aprobación exitosa',
            'mensaje' => $carta
                ? "La solicitud quedó «Aprobada» y se emitió la carta de presentación N.º {$carta->numero_carta}, con el seguro escolar."
                : 'La solicitud quedó «Aprobada».',
            'avisado' => $avisado,
        ]);
    }

    public function rechazar(Request $request, int $solicitud): RedirectResponse
    {
        $solicitud = $this->buscar($request, $solicitud);
        $motivo = $this->textoConAdjuntos($request, 'motivo', 'adjuntos_rechazo');

        $avisado = ($this->cambiarEstado)(
            $solicitud,
            $request->user(),
            CambiarEstadoSolicitud::RECHAZAR,
            $motivo,
            $this->archivos($request, 'adjuntos_rechazo'),
        );

        return $this->volver($solicitud)->with('revision_resultado', [
            'titulo' => 'Solicitud rechazada',
            'mensaje' => 'La solicitud quedó «Rechazada».',
            'avisado' => $avisado,
        ]);
    }

    private function buscar(Request $request, int $solicitud): Solicitud
    {
        return Solicitud::aCargoDe($request->user())->with(['estudiante.usuario', 'modalidad'])->findOrFail($solicitud);
    }

    /**
     * Ventana de aprobación de una convencional: la casilla de datos revisados y el área de la
     * práctica que dirá la carta. Si falta algo, se vuelve a abrir la ventana con los errores.
     */
    private function validarCarta(Request $request): string
    {
        $request->merge(['area' => EmitirCartaPresentacion::limpiarArea($request->input('area'))]);

        return $request->validate([
            'datos_revisados' => ['accepted'],
            'area' => ['required', 'string', 'max:'.EmitirCartaPresentacion::AREA_MAX],
        ], [
            'datos_revisados.accepted' => 'Para aprobar, marca la casilla que declara que revisaste los datos del estudiante.',
            'area.required' => 'Escribe el área en que se realizará la práctica: aparece en la carta.',
            'area.max' => 'El área no puede superar '.EmitirCartaPresentacion::AREA_MAX.' caracteres.',
        ])['area'];
    }

    /**
     * Texto con formato del editor, saneado (vacío o solo espacios no vale), y los
     * archivos opcionales. Se validan juntos para mostrar todos los errores a la vez.
     */
    private function textoConAdjuntos(Request $request, string $campo, string $campoAdjuntos): string
    {
        $request->validate(
            [$campo => ['required', 'string', 'max:'.TextoEnriquecido::LARGO_MAXIMO]] + $this->reglasAdjuntos($campoAdjuntos),
            [
                $campo.'.required' => 'Escribe el comentario antes de enviarlo.',
                $campo.'.max' => 'El comentario es demasiado largo. Acórtalo e inténtalo de nuevo.',
            ] + $this->mensajesAdjuntos($campoAdjuntos),
            $this->nombresAdjuntos($request, $campoAdjuntos),
        );

        $html = TextoEnriquecido::limpiar($request->input($campo));

        if ($html === '') {
            throw ValidationException::withMessages([$campo => 'Escribe el comentario antes de enviarlo.']);
        }

        return $html;
    }

    /** @return list<UploadedFile> */
    private function archivos(Request $request, string $campo): array
    {
        return array_values($request->file($campo, []));
    }

    /** Evidencia opcional: hasta 5 archivos PDF, JPG o PNG de máximo 10 MB cada uno. */
    private function reglasAdjuntos(string $campo): array
    {
        $extensiones = implode(',', AdjuntoObservacion::EXTENSIONES);

        return [
            $campo => ['nullable', 'array', 'max:'.AdjuntoObservacion::MAXIMO],
            // bail: un solo mensaje por archivo, el del primer problema.
            $campo.'.*' => [
                'bail',
                'file',
                'extensions:'.$extensiones,
                'mimes:'.$extensiones,
                'max:'.AdjuntoObservacion::TAMANO_MAX_KB,
            ],
        ];
    }

    private function mensajesAdjuntos(string $campo): array
    {
        $megas = intdiv(AdjuntoObservacion::TAMANO_MAX_KB, 1024);

        return [
            $campo.'.array' => 'Los archivos adjuntos no son válidos. Vuelve a adjuntarlos.',
            $campo.'.max' => 'Puedes adjuntar hasta '.AdjuntoObservacion::MAXIMO.' archivos.',
            $campo.'.*.file' => 'El archivo :attribute no se pudo cargar. Inténtalo de nuevo.',
            // El servidor cortó la subida (límite de PHP) antes de que llegara a la aplicación.
            $campo.'.*.uploaded' => "El archivo :attribute no se pudo cargar. Verifica que pese máximo {$megas} MB e inténtalo de nuevo.",
            $campo.'.*.extensions' => 'El archivo :attribute debe ser PDF, JPG o PNG.',
            $campo.'.*.mimes' => 'El archivo :attribute debe ser PDF, JPG o PNG.',
            $campo.'.*.max' => "El archivo :attribute pesa más de {$megas} MB.",
        ];
    }

    /** Cada archivo se nombra en los mensajes por su nombre («foto.png»), no por su posición. */
    private function nombresAdjuntos(Request $request, string $campo): array
    {
        $archivos = $request->file($campo);
        $nombres = [];

        foreach (is_array($archivos) ? $archivos : [] as $indice => $archivo) {
            if ($archivo instanceof UploadedFile) {
                $nombres[$campo.'.'.$indice] = '«'.$archivo->getClientOriginalName().'»';
            }
        }

        return $nombres;
    }

    private function volver(Solicitud $solicitud): RedirectResponse
    {
        return redirect()->route('staff.practices.show', $solicitud);
    }
}
