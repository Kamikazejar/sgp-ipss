<?php

namespace App\Support;

use App\Models\AdjuntoObservacion;
use App\Models\Documento;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega archivos de una solicitud ya autorizada (el controlador decide quién puede
 * ver la solicitud): sus documentos y los adjuntos de sus observaciones. El archivo
 * debe pertenecer a esa solicitud; si no, 404.
 */
class DescargaDocumento
{
    public static function responder(Solicitud $solicitud, int $documentoId): StreamedResponse
    {
        $documento = $solicitud->documentos()->findOrFail($documentoId);

        return self::entregar(Documento::DISCO, $documento->ruta_almacenamiento, $documento->nombre_original, 'application/pdf');
    }

    public static function adjunto(Solicitud $solicitud, int $adjuntoId): StreamedResponse
    {
        $adjunto = AdjuntoObservacion::whereKey($adjuntoId)
            ->whereHas('observacion', fn ($observacion) => $observacion->where('solicitud_id', $solicitud->id))
            ->firstOrFail();

        return self::entregar(AdjuntoObservacion::DISCO, $adjunto->ruta_almacenamiento, $adjunto->nombre_original, $adjunto->mime_type);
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
