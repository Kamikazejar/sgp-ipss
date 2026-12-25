<?php

namespace App\Http\Requests;

/** Ventana «Solicitar corrección»: el comentario para el estudiante y sus adjuntos. */
class RequestCorrectionRequest extends ObservacionConAdjuntosRequest
{
    protected function campoTexto(): string
    {
        return 'comentario';
    }

    protected function campoAdjuntos(): string
    {
        return 'adjuntos';
    }
}
