<?php

namespace App\Http\Controllers;

use App\Actions\AgregarPlantilla;
use App\Actions\QuitarPlantilla;
use App\Actions\SubirPlantilla;
use App\Http\Requests\StorePlantillaRequest;
use App\Http\Requests\UpdatePlantillaRequest;
use App\Models\Modalidad;
use App\Models\TipoDocumento;
use App\Support\DescargaDocumento;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Plantillas descargables: las sube, reemplaza o quita quien tenga la casilla
 * "plantillas.gestionar" (de inicio, Dirección y Coordinación) y el administrador, sin
 * pedirle nada a soporte. Las descarga cualquier persona con sesión.
 *
 * La pantalla muestra siempre la ficha de inscripción y el RTM (TipoDocumento::CON_PLANTILLA_FIJA).
 * Con «Agregar otra plantilla» se suma una para otro documento del formulario oficial (por
 * ejemplo, un certificado, que sigue pidiéndose donde ya se pedía) o para un documento nuevo:
 * se crea su tipo de documento y se pide en las modalidades que se marquen, al final de su
 * lista de documentos. Si no se marca ninguna, solo se descarga desde el panel del estudiante.
 * Al quitar la plantilla de un documento nuevo, también deja de pedirse en la inscripción.
 *
 * Este controlador muestra la pantalla y vuelve al recuadro con el resultado. Las reglas de
 * cada formulario están en StorePlantillaRequest y UpdatePlantillaRequest, y el trabajo
 * (archivos, transacción y bitácora) en las acciones AgregarPlantilla, SubirPlantilla y
 * QuitarPlantilla.
 */
class TemplateController extends Controller
{
    /** Valor de «Otro documento (escribe su nombre)» en «Agregar otra plantilla». */
    public const DOCUMENTO_NUEVO = 'nuevo';

    /** Código del recuadro «Agregar otra plantilla» (para el ancla y el mensaje de resultado). */
    public const RECUADRO_AGREGAR = 'agregar';

    public function index(): View
    {
        $paraAgregar = TipoDocumento::paraAgregarPlantilla()
            ->with(['modalidades' => fn ($modalidades) => $modalidades->orderBy('modalidades.id')])
            ->orderBy('nombre')
            ->get();

        return view('plantillas.index', [
            'tipos' => TipoDocumento::enPantallaDePlantillas()
                ->with(['modalidades' => fn ($modalidades) => $modalidades->orderBy('modalidades.id'), 'plantillaActualizadaPor'])
                ->orderBy('id')
                ->get(),
            'delFormulario' => $paraAgregar->filter->esDelFormularioOficial(),
            'otros' => $paraAgregar->reject->esDelFormularioOficial(),
            'modalidades' => Modalidad::activas()->orderBy('id')->get(),
        ]);
    }

    public function store(StorePlantillaRequest $request, AgregarPlantilla $agregar): RedirectResponse
    {
        $datos = $request->validated();

        $resultado = $agregar(
            $datos['documento'] === self::DOCUMENTO_NUEVO
                ? $datos['nombre']
                : TipoDocumento::where('codigo', $datos['documento'])->firstOrFail(),
            $request->file('plantilla'),
            $request->user(),
            $datos['modalidades'] ?? [],
            (bool) ($datos['obligatorio'] ?? true),
            ($datos['instrucciones'] ?? '') ?: null,
        );

        $tipo = $resultado['tipo'];

        if ($request->esDelFormularioOficial()) {
            $donde = ', junto al documento en el formulario de inscripción y en su panel.';
        } elseif ($resultado['pedidoEn']->isNotEmpty()) {
            $donde = '. «'.$tipo->nombre.'» ya se pide en la inscripción de '.$resultado['pedidoEn']->pluck('nombre')->join(', ', ' y ')
                .', con el enlace para descargarla.';
        } else {
            $donde = ' desde su panel, en «Plantillas y formatos».';
        }

        return $this->volver($tipo->codigo, 'Plantilla agregada. Los estudiantes ya descargan «'.$resultado['nombre'].'»'.$donde);
    }

    public function update(UpdatePlantillaRequest $request, TipoDocumento $tipo, SubirPlantilla $subir): RedirectResponse
    {
        $resultado = $subir($tipo, $request->file('plantilla'), $request->user());

        return $this->volver($tipo->codigo, ($resultado['reemplazo'] ? 'Plantilla reemplazada.' : 'Plantilla subida.')
            .' Los estudiantes ya descargan «'.$resultado['nombre'].'».');
    }

    public function destroy(Request $request, TipoDocumento $tipo, QuitarPlantilla $quitar): RedirectResponse
    {
        abort_if($tipo->generado_por_sistema, 404);

        $dejaDePedirseEn = $quitar($tipo, $request->user());

        // Sin plantilla, solo la ficha y el RTM conservan su recuadro: el mensaje va donde quede.
        $recuadro = $tipo->tieneRecuadroFijo() ? $tipo->codigo : self::RECUADRO_AGREGAR;

        if ($dejaDePedirseEn === null) {
            return $this->volver($recuadro, '«'.$tipo->nombre.'» ya no tenía plantilla.');
        }

        if ($tipo->tieneRecuadroFijo()) {
            return $this->volver($recuadro, 'Plantilla quitada. Los estudiantes ya no ven el enlace para descargarla.');
        }

        return $this->volver($recuadro, 'Plantilla de «'.$tipo->nombre.'» quitada: los estudiantes ya no la ven'
            .($dejaDePedirseEn !== [] ? ', ya no se pide en la inscripción' : '')
            .' y su recuadro salió de la lista. Puedes volver a agregarla aquí.');
    }

    /** Cualquier persona con sesión: el estudiante la baja desde el formulario o su panel. */
    public function download(TipoDocumento $tipo): StreamedResponse
    {
        return DescargaDocumento::plantilla($tipo);
    }

    /** Vuelve a la pantalla, al recuadro indicado, con el resultado dentro de ese recuadro. */
    private function volver(string $recuadro, string $mensaje): RedirectResponse
    {
        return redirect()->to(route('staff.templates.index').'#plantilla-'.$recuadro)
            ->with('plantillas_resultado', ['codigo' => $recuadro, 'mensaje' => $mensaje]);
    }
}
