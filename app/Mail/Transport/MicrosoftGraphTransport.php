<?php

namespace App\Mail\Transport;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Envía el correo con Microsoft Graph (sendMail), con autenticación moderna (OAuth 2.0): la
 * plataforma se identifica ante Microsoft Entra ID con los datos de su aplicación, sin la
 * contraseña de ningún buzón, y envía desde el buzón de MAIL_FROM_ADDRESS.
 *
 * Está apagado: solo se usa con MAIL_MAILER=microsoft-graph (README, sección 18). Los avisos no
 * saben qué transporte los envía. Si Microsoft rechaza el correo o no responde, se lanza
 * TransportException, como con cualquier servidor de correo, y AvisoSolicitud lo registra con
 * error.
 */
class MicrosoftGraphTransport extends AbstractTransport
{
    private const URL_TOKEN = 'https://login.microsoftonline.com/%s/oauth2/v2.0/token';

    private const URL_ENVIO = 'https://graph.microsoft.com/v1.0/users/%s/sendMail';

    /** Máximo por petición: el aviso se envía mientras la persona espera la pantalla. */
    private const SEGUNDOS_DE_ESPERA = 15;

    public function __construct(
        private readonly string $tenantId,
        private readonly string $clientId,
        private readonly string $clientSecret,
    ) {
        if ($tenantId === '' || $clientId === '' || $clientSecret === '') {
            throw new InvalidArgumentException('Para enviar correo con Microsoft Graph faltan MAIL_MICROSOFT_TENANT_ID, MAIL_MICROSOFT_CLIENT_ID o MAIL_MICROSOFT_CLIENT_SECRET en el .env.');
        }

        parent::__construct();
    }

    public function __toString(): string
    {
        return 'microsoft-graph';
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $buzon = $message->getEnvelope()->getSender()->getAddress();
        $url = sprintf(self::URL_ENVIO, rawurlencode($buzon));
        $cuerpo = ['message' => $this->mensaje($email)];

        $respuesta = $this->publicar($url, $cuerpo);

        // El permiso guardado venció o se revocó antes de tiempo: se pide otro, una sola vez.
        if ($respuesta->status() === 401) {
            Cache::forget($this->claveToken());
            $respuesta = $this->publicar($url, $cuerpo);
        }

        if (! $respuesta->successful()) {
            throw new TransportException($this->describir('Microsoft Graph no aceptó el correo', $respuesta), $respuesta->status());
        }
    }

    /** @param  array<string, mixed>  $cuerpo */
    private function publicar(string $url, array $cuerpo): Response
    {
        try {
            return Http::withToken($this->token())->acceptJson()->timeout(self::SEGUNDOS_DE_ESPERA)->post($url, $cuerpo);
        } catch (ConnectionException $error) {
            throw new TransportException('No se pudo conectar con Microsoft Graph: '.$error->getMessage(), 0, $error);
        }
    }

    /** Permiso de acceso (token) de la aplicación. Dura cerca de una hora y se reutiliza desde la caché. */
    private function token(): string
    {
        $token = Cache::get($this->claveToken());

        return is_string($token) ? $token : $this->pedirToken();
    }

    private function pedirToken(): string
    {
        try {
            $respuesta = Http::asForm()->acceptJson()->timeout(self::SEGUNDOS_DE_ESPERA)
                ->post(sprintf(self::URL_TOKEN, rawurlencode($this->tenantId)), [
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ]);
        } catch (ConnectionException $error) {
            throw new TransportException('No se pudo conectar con Microsoft Entra ID: '.$error->getMessage(), 0, $error);
        }

        $token = $respuesta->json('access_token');

        if (! $respuesta->successful() || ! is_string($token) || $token === '') {
            throw new TransportException($this->describir('Microsoft Entra ID no entregó el permiso para enviar correo', $respuesta), $respuesta->status());
        }

        // Se guarda hasta 5 minutos antes de que venza.
        $segundos = (int) $respuesta->json('expires_in') - 300;

        if ($segundos > 0) {
            Cache::put($this->claveToken(), $token, $segundos);
        }

        return $token;
    }

    private function claveToken(): string
    {
        return 'microsoft-graph-token:'.$this->tenantId.':'.$this->clientId;
    }

    /**
     * El correo en el formato de Graph (recurso message): asunto, texto, destinatarios,
     * dirección de respuesta y adjuntos. Graph acepta un solo cuerpo: el HTML si lo hay.
     *
     * @return array<string, mixed>
     */
    private function mensaje(Email $email): array
    {
        $html = $email->getHtmlBody();

        return array_filter([
            'subject' => $email->getSubject(),
            'body' => $html !== null
                ? ['contentType' => 'HTML', 'content' => $html]
                : ['contentType' => 'Text', 'content' => $email->getTextBody() ?? ''],
            'toRecipients' => $this->direcciones($email->getTo()),
            'ccRecipients' => $this->direcciones($email->getCc()),
            'bccRecipients' => $this->direcciones($email->getBcc()),
            'replyTo' => $this->direcciones($email->getReplyTo()),
            'attachments' => array_map($this->adjunto(...), $email->getAttachments()),
        ]);
    }

    /**
     * @param  list<Address>  $direcciones
     * @return list<array{emailAddress: array<string, string>}>
     */
    private function direcciones(array $direcciones): array
    {
        return array_map(fn (Address $direccion): array => ['emailAddress' => array_filter([
            'address' => $direccion->getAddress(),
            'name' => $direccion->getName(),
        ])], $direcciones);
    }

    /**
     * Un archivo adjunto. Una imagen dentro del texto (cid:…) va como inline, con el mismo
     * identificador que usa el HTML.
     *
     * @return array<string, mixed>
     */
    private function adjunto(DataPart $adjunto): array
    {
        $datos = [
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'name' => $adjunto->getFilename() ?? 'adjunto',
            'contentType' => $adjunto->getContentType(),
            'contentBytes' => base64_encode($adjunto->getBody()),
        ];

        if ($adjunto->getDisposition() === 'inline') {
            $datos['isInline'] = true;
            $datos['contentId'] = $adjunto->hasContentId() ? $adjunto->getContentId() : $adjunto->getFilename();
        }

        return $datos;
    }

    /** El motivo, con el detalle que da Microsoft (código, mensaje e identificador de la petición) para que TI lo busque. */
    private function describir(string $motivo, Response $respuesta): string
    {
        $codigo = $respuesta->json('error.code') ?? $respuesta->json('error');
        $detalle = $respuesta->json('error.message') ?? $respuesta->json('error_description');
        $peticion = $respuesta->header('request-id');

        return $motivo.' (HTTP '.$respuesta->status().(is_string($codigo) ? ', '.$codigo : '').')'
            .(is_string($detalle) ? ': '.$detalle : '')
            .($peticion !== '' ? ' [request-id: '.$peticion.']' : '');
    }
}
