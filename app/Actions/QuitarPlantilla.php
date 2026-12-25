<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Quita la plantilla de un documento (pantalla Plantillas): los estudiantes ya no la
 * descargan. Un documento agregado desde esa pantalla (fuera del formulario oficial) se pide
 * solo mientras tenga plantilla, así que también deja de pedirse en la inscripción. Las
 * solicitudes ya enviadas conservan lo que subieron.
 *
 * El archivo se borra solo si el cambio se guardó. Queda en la bitácora (quitar_plantilla).
 */
class QuitarPlantilla
{
    /**
     * @return list<string>|null Códigos de las modalidades donde dejó de pedirse ([] si no se
     *                           pedía en ninguna); null si el documento ya no tenía plantilla.
     */
    public function __invoke(TipoDocumento $tipo, Usuario $autor): ?array
    {
        $anterior = DB::transaction(function () use ($tipo, $autor) {
            $fila = TipoDocumento::whereKey($tipo->id)->lockForUpdate()->firstOrFail();

            if ($fila->plantilla_ruta === null) {
                return null;
            }

            $anterior = ['ruta' => $fila->plantilla_ruta, 'nombre' => $fila->plantilla_nombre, 'pedido_en' => []];

            $fila->fill([
                'plantilla_ruta' => null,
                'plantilla_nombre' => null,
                'plantilla_actualizada_en' => now(),
                'plantilla_actualizada_por' => $autor->id,
            ])->save();

            $detalle = ['tipo_documento' => $fila->codigo, 'antes' => $anterior['nombre']];

            if (! $fila->esDelFormularioOficial()) {
                $anterior['pedido_en'] = $fila->modalidades()->orderBy('modalidades.id')->pluck('codigo')->all();

                if ($anterior['pedido_en'] !== []) {
                    $fila->modalidades()->detach();
                    $detalle['deja_de_pedirse_en'] = $anterior['pedido_en'];
                }
            }

            BitacoraAuditoria::registrar('quitar_plantilla', $fila, $detalle);

            return $anterior;
        });

        if ($anterior === null) {
            return null;
        }

        Storage::disk(Documento::DISCO)->delete($anterior['ruta']);

        return $anterior['pedido_en'];
    }
}
