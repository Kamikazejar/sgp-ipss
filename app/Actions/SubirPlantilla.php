<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sube o reemplaza la plantilla descargable de un documento (pantalla Plantillas). Hay una
 * plantilla por tipo de documento (columnas plantilla_* de tipos_documentos).
 *
 * El archivo anterior se borra solo si el cambio se guardó; si algo falla, se borra el nuevo.
 * Cada cambio queda en la bitácora (subir_plantilla).
 */
class SubirPlantilla
{
    /**
     * @param  UploadedFile  $archivo  Ya validado (PlantillaRequest): Word, Excel o PDF.
     * @param  (Closure(TipoDocumento): void)|null  $ademas  Corre dentro del mismo cambio, con la fila del documento bloqueada.
     * @return array{nombre: string, reemplazo: bool} El nombre con que se descarga y si reemplazó a otra.
     */
    public function __invoke(TipoDocumento $tipo, UploadedFile $archivo, Usuario $autor, ?Closure $ademas = null): array
    {
        $extension = strtolower($archivo->getClientOriginalExtension());
        $nombre = $this->nombreDeDescarga($archivo, $tipo, $extension);

        $ruta = Storage::disk(Documento::DISCO)->putFileAs(
            TipoDocumento::PLANTILLA_CARPETA,
            $archivo,
            Str::random(40).'.'.$extension,
        );

        try {
            $anterior = DB::transaction(function () use ($tipo, $autor, $ruta, $nombre, $ademas) {
                $fila = TipoDocumento::whereKey($tipo->id)->lockForUpdate()->firstOrFail();
                $anterior = ['ruta' => $fila->plantilla_ruta, 'nombre' => $fila->plantilla_nombre];

                $fila->fill([
                    'plantilla_ruta' => $ruta,
                    'plantilla_nombre' => $nombre,
                    'plantilla_actualizada_en' => now(),
                    'plantilla_actualizada_por' => $autor->id,
                ])->save();

                BitacoraAuditoria::registrar('subir_plantilla', $fila, [
                    'tipo_documento' => $fila->codigo,
                    'antes' => $anterior['nombre'],
                    'despues' => $nombre,
                ]);

                if ($ademas) {
                    $ademas($fila);
                }

                return $anterior;
            });
        } catch (Throwable $excepcion) {
            Storage::disk(Documento::DISCO)->delete($ruta);

            throw $excepcion;
        }

        if ($anterior['ruta']) {
            Storage::disk(Documento::DISCO)->delete($anterior['ruta']);
        }

        return ['nombre' => $nombre, 'reemplazo' => $anterior['ruta'] !== null];
    }

    /**
     * Nombre con que se descarga: el del archivo subido, sin caracteres que Windows no
     * acepta en un nombre. Si no queda nada, el nombre del documento.
     */
    private function nombreDeDescarga(UploadedFile $archivo, TipoDocumento $tipo, string $extension): string
    {
        $base = pathinfo($archivo->getClientOriginalName(), PATHINFO_FILENAME);
        $base = trim(preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]+/u', ' ', $base) ?? '');
        $base = trim(preg_replace('/\s+/u', ' ', $base) ?? '', ' .');

        if ($base === '') {
            $base = $tipo->nombre;
        }

        return Str::limit($base, 150, '').'.'.$extension;
    }
}
