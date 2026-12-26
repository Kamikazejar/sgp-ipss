<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateConfiguracionRequest;
use App\Models\BitacoraAuditoria;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Configuración institucional: solo el administrador (gate administrar-sistema).
 * Datos e imágenes que usan la carta de presentación y los avisos de EVA
 * (ver App\Models\ConfiguracionInstitucional). Cada cambio queda en la bitácora.
 * Las reglas están en UpdateConfiguracionRequest.
 */
class InstitutionalSettingsController extends Controller
{
    public function edit(): View
    {
        $imagenes = [];

        foreach (ConfiguracionInstitucional::CLAVES as $clave => $definicion) {
            if ($definicion['tipo'] === ConfiguracionInstitucional::IMAGEN) {
                $imagenes[$clave] = ConfiguracionInstitucional::imagen($clave);
            }
        }

        return view('configuracion.editar', [
            'secciones' => collect(ConfiguracionInstitucional::CLAVES)->groupBy('seccion', preserveKeys: true),
            'valores' => ConfiguracionInstitucional::valores(),
            'imagenes' => $imagenes,
            'faltantes' => ConfiguracionInstitucional::faltantesParaLaCarta(),
        ]);
    }

    public function update(UpdateConfiguracionRequest $request): RedirectResponse
    {
        $validado = $request->validated();

        $filas = ConfiguracionInstitucional::all()->keyBy('clave');
        $cambios = [];
        $nuevas = [];
        $anteriores = [];

        try {
            DB::transaction(function () use ($request, $validado, $filas, &$cambios, &$nuevas, &$anteriores) {
                foreach (ConfiguracionInstitucional::CLAVES as $clave => $definicion) {
                    $fila = $filas->get($clave) ?? new ConfiguracionInstitucional([
                        'clave' => $clave,
                        'tipo_valor' => $definicion['tipo'],
                    ]);

                    $detalle = $definicion['tipo'] === ConfiguracionInstitucional::TEXTO
                        ? $this->cambiarTexto($fila, $validado['valores'][$clave] ?? null)
                        : $this->cambiarImagen($fila, $request, $clave, $nuevas, $anteriores);

                    if ($detalle === null) {
                        continue;
                    }

                    $fila->actualizado_por = $request->user()->id;
                    $fila->save();

                    BitacoraAuditoria::registrar('editar_configuracion', $fila, ['clave' => $clave] + $detalle);
                    $cambios[] = $definicion['seccion'].': '.$definicion['etiqueta'];
                }
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Documento::DISCO)->delete($nuevas);

            throw $excepcion;
        }

        Storage::disk(Documento::DISCO)->delete($anteriores);

        return redirect()->route('admin.settings.edit')->with('configuracion_resultado', [
            'titulo' => $cambios ? 'Configuración guardada.' : 'No había cambios que guardar.',
            'detalle' => $cambios,
        ]);
    }

    /** @return array{antes: ?string, despues: ?string}|null NULL si no cambió. */
    private function cambiarTexto(ConfiguracionInstitucional $fila, ?string $valor): ?array
    {
        $valor = $valor === null ? null : str_replace("\r\n", "\n", trim($valor));
        $valor = $valor === '' ? null : $valor;

        if ($valor === $fila->valor) {
            return null;
        }

        $antes = $fila->valor;
        $fila->valor = $valor;

        return ['antes' => $antes, 'despues' => $valor];
    }

    /**
     * Sube, reemplaza o quita una imagen. El archivo anterior se borra solo si todo se guardó.
     *
     * @param  list<string>  $nuevas
     * @param  list<string>  $anteriores
     * @return array{imagen: string}|null NULL si no cambió.
     */
    private function cambiarImagen(ConfiguracionInstitucional $fila, Request $request, string $clave, array &$nuevas, array &$anteriores): ?array
    {
        $archivo = $request->file('imagenes.'.$clave);

        if ($archivo) {
            $ruta = Storage::disk(Documento::DISCO)->putFile(ConfiguracionInstitucional::CARPETA, $archivo);
            $nuevas[] = $ruta;
            $cambio = $fila->valor ? 'reemplazada' : 'subida';
        } elseif ($request->boolean('quitar.'.$clave) && $fila->valor) {
            $ruta = null;
            $cambio = 'quitada';
        } else {
            return null;
        }

        if ($fila->valor) {
            $anteriores[] = $fila->valor;
        }

        $fila->valor = $ruta;

        return ['imagen' => $cambio];
    }
}
