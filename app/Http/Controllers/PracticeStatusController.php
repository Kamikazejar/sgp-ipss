<?php

namespace App\Http\Controllers;

use App\Actions\CambiarEstadoSolicitud;
use App\Http\Requests\ApproveSolicitudRequest;
use App\Http\Requests\RejectSolicitudRequest;
use App\Http\Requests\RequestCorrectionRequest;
use App\Http\Requests\SolicitudACargoRequest;
use App\Models\Solicitud;
use Illuminate\Http\RedirectResponse;

/**
 * Botones del recuadro "Estado" en la solicitud (ver CambiarEstadoSolicitud).
 * Cada funcionario solo actúa sobre solicitudes de sus carreras; las demás dan 404,
 * igual que al verlas (SolicitudACargoRequest las busca antes de validar).
 *
 * Las ventanas de corrección y de rechazo tienen cada una su campo de archivos
 * (adjuntos y adjuntos_rechazo): así, si hay errores, se vuelve a abrir la ventana
 * que corresponde.
 */
class PracticeStatusController extends Controller
{
    public function __construct(private CambiarEstadoSolicitud $cambiarEstado) {}

    public function take(SolicitudACargoRequest $request): RedirectResponse
    {
        $solicitud = $request->solicitud();

        $avisado = ($this->cambiarEstado)($solicitud, $request->user(), CambiarEstadoSolicitud::TOMAR);

        return $this->volver($solicitud)->with('practice_success', 'La solicitud quedó «En revisión». '.($avisado
            ? 'Se avisó al estudiante en la plataforma y por correo.'
            : 'No se pudo enviar el correo al estudiante: verá el aviso en su panel al ingresar.'));
    }

    public function requestCorrection(RequestCorrectionRequest $request): RedirectResponse
    {
        $solicitud = $request->solicitud();

        $avisado = ($this->cambiarEstado)(
            $solicitud,
            $request->user(),
            CambiarEstadoSolicitud::CORREGIR,
            $request->texto(),
            $request->adjuntos(),
        );

        return $this->volver($solicitud)->with('revision_resultado', [
            'titulo' => 'Enviado con éxito',
            'mensaje' => 'La solicitud quedó «Pendiente de estudiante».',
            'avisado' => $avisado,
        ]);
    }

    public function approve(ApproveSolicitudRequest $request): RedirectResponse
    {
        $solicitud = $request->solicitud();

        $avisado = ($this->cambiarEstado)($solicitud, $request->user(), CambiarEstadoSolicitud::APROBAR, areaCarta: $request->areaCarta());
        $carta = $solicitud->seguroEscolar;

        return $this->volver($solicitud)->with('revision_resultado', [
            'titulo' => 'Aprobación exitosa',
            'mensaje' => $carta
                ? "La solicitud quedó «Aprobada» y se emitió la carta de presentación N.º {$carta->numero_carta}, con el seguro escolar."
                : 'La solicitud quedó «Aprobada».',
            'avisado' => $avisado,
        ]);
    }

    public function reject(RejectSolicitudRequest $request): RedirectResponse
    {
        $solicitud = $request->solicitud();

        $avisado = ($this->cambiarEstado)(
            $solicitud,
            $request->user(),
            CambiarEstadoSolicitud::RECHAZAR,
            $request->texto(),
            $request->adjuntos(),
        );

        return $this->volver($solicitud)->with('revision_resultado', [
            'titulo' => 'Solicitud rechazada',
            'mensaje' => 'La solicitud quedó «Rechazada».',
            'avisado' => $avisado,
        ]);
    }

    private function volver(Solicitud $solicitud): RedirectResponse
    {
        return redirect()->route('staff.practices.show', $solicitud);
    }
}
