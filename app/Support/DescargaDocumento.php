<?php

namespace App\Support;

use App\Models\Documento;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega un documento de una solicitud ya autorizada (el controlador decide quién
 * puede ver la solicitud). El documento debe pertenecer a esa solicitud.
 */
class DescargaDocumento
{
    public static function responder(Solicitud $solicitud, int $documentoId): StreamedResponse
    {
        $documento = $solicitud->documentos()->findOrFail($documentoId);
        $disco = Storage::disk(Documento::DISCO);

        abort_unless($disco->exists($documento->ruta_almacenamiento), 404);

        return $disco->download($documento->ruta_almacenamiento, $documento->nombre_original, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
