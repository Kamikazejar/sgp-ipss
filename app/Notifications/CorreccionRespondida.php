<?php

namespace App\Notifications;

use App\Models\Notificacion;
use App\Models\Solicitud;
use Illuminate\Support\Arr;

/**
 * Aviso por correo al funcionario que pidió la corrección, cuando el estudiante responde.
 * Solo a él, para no llenar de correos a quienes tienen muchas solicitudes; los demás
 * funcionarios a cargo ven la respuesta en su panel de gestión.
 * El comentario del estudiante no se copia: se lee en la plataforma.
 */
class CorreccionRespondida extends AvisoDeSolicitud
{
    /**
     * @param  list<string>  $documentos  Nombres de los documentos que el estudiante reemplazó.
     */
    public function __construct(
        Solicitud $solicitud,
        public readonly array $documentos,
        public readonly bool $conComentario,
    ) {
        parent::__construct($solicitud);
    }

    public function asunto(): string
    {
        return "El estudiante respondió las correcciones de la solicitud N.º {$this->solicitud->folio}";
    }

    public function enlace(): string
    {
        return route('staff.practices.show', $this->solicitud->id).'#observaciones';
    }

    public function tipoNotificacion(): string
    {
        return Notificacion::TIPO_RESPUESTA;
    }

    protected function textoBoton(): string
    {
        return 'Ver la respuesta';
    }

    protected function lineas(): array
    {
        $estudiante = $this->solicitud->estudiante->usuario->nombre_completo;
        $nombres = Arr::join(array_map(fn (string $nombre) => "«{$nombre}»", $this->documentos), ', ', ' y ');

        return [
            "{$estudiante} respondió las correcciones que pediste en la solicitud de práctica N.º {$this->solicitud->folio}. "
                .'La solicitud volvió a «En revisión».',
            match (count($this->documentos)) {
                0 => '',
                1 => "Reemplazó el documento {$nombres}.",
                default => "Reemplazó los documentos {$nombres}.",
            },
            match (true) {
                ! $this->conComentario => '',
                $this->documentos === [] => 'Dejó un comentario, que puedes leer en la plataforma.',
                default => 'También dejó un comentario, que puedes leer en la plataforma.',
            },
        ];
    }
}
