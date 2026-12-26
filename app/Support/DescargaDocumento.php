<?php

namespace App\Support;

use App\Models\AdjuntoObservacion;
use App\Models\Documento;
use App\Models\Solicitud;
use App\Models\TipoDocumento;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega archivos de una solicitud ya autorizada (el controlador decide quién puede
 * ver la solicitud): sus documentos y los adjuntos de sus observaciones. El archivo
 * debe pertenecer a esa solicitud; si no, 404. También entrega las plantillas
 * descargables, que puede bajar cualquier persona con sesión.
 */
class DescargaDocumento
{
    public static function responder(Solicitud $solicitud, int $documentoId): StreamedResponse
    {
        // Los que genera la plataforma (la carta) no son PDF: se ven con carta().
        $documento = $solicitud->documentos()
            ->whereRelation('tipoDocumento', 'generado_por_sistema', false)
            ->findOrFail($documentoId);

        return self::entregar(Documento::DISCO, $documento->ruta_almacenamiento, $documento->nombre_original, 'application/pdf');
    }

    public static function adjunto(Solicitud $solicitud, int $adjuntoId): StreamedResponse
    {
        $adjunto = AdjuntoObservacion::whereKey($adjuntoId)
            ->whereHas('observacion', fn ($observacion) => $observacion->where('solicitud_id', $solicitud->id))
            ->firstOrFail();

        return self::entregar(AdjuntoObservacion::DISCO, $adjunto->ruta_almacenamiento, $adjunto->nombre_original, $adjunto->mime_type);
    }

    public static function plantilla(TipoDocumento $tipo): StreamedResponse
    {
        abort_unless($tipo->tienePlantilla(), 404);

        return self::entregar(Documento::DISCO, $tipo->plantilla_ruta, $tipo->plantilla_nombre, $tipo->plantillaTipoContenido());
    }

    /**
     * La carta de presentación guardada al aprobar, para verla e imprimirla en el navegador.
     * Es la única página que se entrega en línea: la armó la plataforma (los datos van
     * escapados) y no necesita nada más que sus estilos, sus imágenes incrustadas y el botón
     * de imprimir. Igual se abre aislada (sandbox): no puede leer la sesión ni la aplicación.
     */
    public static function carta(Solicitud $solicitud): Response
    {
        $documento = $solicitud->seguroEscolar?->documento;
        $almacen = Storage::disk(Documento::DISCO);

        abort_unless($documento && $almacen->exists($documento->ruta_almacenamiento), 404);

        return response($almacen->get($documento->ruta_almacenamiento), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src data:; style-src 'unsafe-inline'; "
                ."script-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'; "
                .'sandbox allow-scripts allow-modals',
        ]);
    }

    /** Siempre como descarga (no se abre en el navegador) y sin que el navegador adivine el tipo. */
    private static function entregar(string $disco, string $ruta, string $nombre, string $tipo): StreamedResponse
    {
        $almacen = Storage::disk($disco);

        abort_unless($almacen->exists($ruta), 404);

        return $almacen->download($ruta, $nombre, [
            'Content-Type' => $tipo,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
