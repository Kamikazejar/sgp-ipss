<?php

namespace App\Notifications;

use App\Models\Solicitud;
use App\Models\Usuario;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo sobre una solicitud. El mismo asunto y texto quedan en la tabla notificaciones
 * (App\Support\AvisoSolicitud). Los mensajes con formato y sus archivos se leen en la
 * plataforma: el correo solo avisa y lleva a la solicitud.
 */
abstract class AvisoDeSolicitud extends Notification
{
    public function __construct(public readonly Solicitud $solicitud) {}

    abstract public function asunto(): string;

    /** Adónde lleva el botón del correo y el aviso del panel. */
    abstract public function enlace(): string;

    /** Valor de notificaciones.tipo (constantes TIPO_ de App\Models\Notificacion). */
    abstract public function tipoNotificacion(): string;

    abstract protected function textoBoton(): string;

    /** @return list<string> Párrafos del aviso (las líneas vacías se omiten). */
    abstract protected function lineas(): array;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Texto del aviso, tal como se guarda en la tabla notificaciones. */
    public function mensaje(): string
    {
        return implode("\n\n", $this->parrafos());
    }

    public function toMail(Usuario $notifiable): MailMessage
    {
        $correo = (new MailMessage)
            ->subject($this->asunto().' - '.config('app.name'))
            ->greeting('Hola, '.$notifiable->nombre);

        foreach ($this->parrafos() as $parrafo) {
            $correo->line($parrafo);
        }

        return $correo
            ->action($this->textoBoton(), $this->enlace())
            ->salutation('Saludos, '.config('app.name'));
    }

    /** @return list<string> */
    private function parrafos(): array
    {
        return array_values(array_filter($this->lineas(), fn (string $linea) => $linea !== ''));
    }
}
