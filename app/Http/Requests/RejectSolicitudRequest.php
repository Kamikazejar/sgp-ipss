<?php

namespace App\Http\Requests;

/** Ventana «Rechazar»: el motivo, obligatorio, y sus adjuntos. */
class RejectSolicitudRequest extends ObservacionConAdjuntosRequest
{
    protected function campoTexto(): string
    {
        return 'motivo';
    }

    protected function campoAdjuntos(): string
    {
        return 'adjuntos_rechazo';
    }
}
