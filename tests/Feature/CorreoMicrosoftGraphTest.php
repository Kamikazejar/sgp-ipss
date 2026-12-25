<?php

use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Notifications\SolicitudRevisada;
use App\Support\AvisoSolicitud;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Exception\TransportException;

/*
| Correo con Microsoft 365 por Microsoft Graph (App\Mail\Transport\MicrosoftGraphTransport).
| Viene apagado (MAIL_MAILER=log). Estas pruebas lo encienden y simulan las respuestas de
| Microsoft Entra ID y de Graph: nunca se conectan a Microsoft.
*/

beforeEach(function () {
    Http::preventStrayRequests();
});

/** MAIL_MAILER=microsoft-graph, con el buzón del IPSS y datos inventados de la aplicación. */
function encenderCorreoGraph(): void
{
    config([
        'mail.default' => 'microsoft-graph',
        'mail.from.address' => 'buzon.de.practicas@ipss.cl',
        'mail.mailers.microsoft-graph.tenant_id' => 'tenant-de-prueba',
        'mail.mailers.microsoft-graph.client_id' => 'aplicacion-de-prueba',
        'mail.mailers.microsoft-graph.client_secret' => 'secreto-de-prueba',
    ]);
}

/** Microsoft cuando todo está bien: Entra ID entrega el permiso y Graph acepta el correo (202). */
function microsoftAceptaElCorreo(): void
{
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'token-de-prueba']),
        'graph.microsoft.com/*' => Http::response(null, 202),
    ]);
}

/** @return Collection<int, Request> */
function peticionesA(string $sitio): Collection
{
    return Http::recorded(fn (Request $peticion) => str_starts_with($peticion->url(), "https://{$sitio}/"))
        ->map(fn (array $par) => $par[0])
        ->values();
}

function enviarCorreoDePrueba(string $asunto = 'Prueba'): void
{
    Mail::raw('Texto de prueba', fn (Message $correo) => $correo->to('estudiante@estudiante.ipss.cl')->subject($asunto));
}

test('viene apagado: el .env de ejemplo deja el correo en el registro local y nada se conecta a Microsoft', function () {
    $ejemplo = file_get_contents(base_path('.env.example'));

    expect($ejemplo)->toMatch('/^MAIL_MAILER=log$/m')
        ->toMatch('/^MAIL_MICROSOFT_TENANT_ID=$/m')
        ->toMatch('/^MAIL_MICROSOFT_CLIENT_ID=$/m')
        ->toMatch('/^MAIL_MICROSOFT_CLIENT_SECRET=$/m');

    // Con otro servidor (aquí, el de las pruebas), enviar un correo no toca a Microsoft.
    Http::fake();
    enviarCorreoDePrueba();

    Http::assertNothingSent();
});

test('un aviso de la plataforma sale por Graph desde el buzón del IPSS, igual que con cualquier servidor', function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    encenderCorreoGraph();
    microsoftAceptaElCorreo();

    $solicitud = crearSolicitud(crearEstudiante());
    $estudiante = $solicitud->estudiante->usuario;

    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))
        ->post(route('staff.practices.take', $solicitud))
        ->assertSessionHas('practice_success', 'La solicitud quedó «En revisión». Se avisó al estudiante en la plataforma y por correo.');

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Notificacion::where('canal', Notificacion::CANAL_CORREO)->sole()->estado_envio)->toBe(Notificacion::ENVIO_ENVIADO);

    // El permiso se pide a Entra ID con los datos de la aplicación (OAuth 2.0), sin la contraseña de un buzón.
    $permiso = peticionesA('login.microsoftonline.com')->sole();

    expect($permiso->url())->toBe('https://login.microsoftonline.com/tenant-de-prueba/oauth2/v2.0/token')
        ->and($permiso->isForm())->toBeTrue()
        ->and($permiso->data())->toBe([
            'client_id' => 'aplicacion-de-prueba',
            'client_secret' => 'secreto-de-prueba',
            'scope' => 'https://graph.microsoft.com/.default',
            'grant_type' => 'client_credentials',
        ]);

    $envio = peticionesA('graph.microsoft.com')->sole();
    $correo = $envio['message'];

    expect($envio->url())->toBe('https://graph.microsoft.com/v1.0/users/buzon.de.practicas%40ipss.cl/sendMail')
        ->and($envio->hasHeader('Authorization', 'Bearer token-de-prueba'))->toBeTrue()
        ->and($correo['subject'])->toBe("Tu solicitud N.º {$solicitud->folio} ha cambiado de estado: En revisión - ".config('app.name'))
        ->and(array_column(array_column($correo['toRecipients'], 'emailAddress'), 'address'))->toBe([$estudiante->email])
        ->and($correo['body']['contentType'])->toBe('HTML')
        ->and($correo['body']['content'])->toContain('Hola, '.$estudiante->nombre)
        ->toContain('Ver mi solicitud')
        ->toContain(route('student.practices.show', $solicitud))
        ->and($correo)->not->toHaveKeys(['ccRecipients', 'bccRecipients', 'attachments']);
});

test('el permiso de Entra ID se pide una vez y se reutiliza hasta poco antes de vencer', function () {
    encenderCorreoGraph();
    microsoftAceptaElCorreo();

    enviarCorreoDePrueba('Primero');

    // Otra petición web crea otro transporte: el permiso sigue en la caché.
    Mail::purge('microsoft-graph');
    enviarCorreoDePrueba('Segundo');

    expect(peticionesA('login.microsoftonline.com'))->toHaveCount(1)
        ->and(peticionesA('graph.microsoft.com'))->toHaveCount(2);

    // Dura una hora (3599 segundos) y se guarda hasta 5 minutos antes: a los 56 minutos se pide otro.
    $this->travel(56)->minutes();
    enviarCorreoDePrueba('Tercero');

    expect(peticionesA('login.microsoftonline.com'))->toHaveCount(2);
});

test('si Graph no acepta el permiso guardado, pide uno nuevo y reintenta una sola vez', function () {
    encenderCorreoGraph();
    Http::fake([
        'login.microsoftonline.com/*' => Http::sequence()
            ->push(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'token-revocado'])
            ->push(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'token-nuevo']),
        'graph.microsoft.com/*' => Http::sequence()
            ->push(['error' => ['code' => 'InvalidAuthenticationToken', 'message' => 'Access token has expired or is not yet valid.']], 401)
            ->push(null, 202),
    ]);

    enviarCorreoDePrueba();

    $envios = peticionesA('graph.microsoft.com');

    expect($envios)->toHaveCount(2)
        ->and($envios[0]->hasHeader('Authorization', 'Bearer token-revocado'))->toBeTrue()
        ->and($envios[1]->hasHeader('Authorization', 'Bearer token-nuevo'))->toBeTrue();
});

test('si Graph rechaza el correo, el aviso queda con error y el motivo de Microsoft queda registrado', function () {
    sembrarCatalogosDeSolicitudes();
    Exceptions::fake();
    encenderCorreoGraph();
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'token-de-prueba']),
        'graph.microsoft.com/*' => Http::response(
            ['error' => ['code' => 'ErrorAccessDenied', 'message' => 'Access is denied. Check credentials and try again.']],
            403,
            ['request-id' => 'peticion-de-prueba'],
        ),
    ]);

    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);
    $enviado = AvisoSolicitud::enviar($solicitud->estudiante->usuario, new SolicitudRevisada($solicitud, SolicitudRevisada::EN_REVISION));

    expect($enviado)->toBeFalse()
        ->and(Notificacion::where('canal', Notificacion::CANAL_CORREO)->sole()->estado_envio)->toBe(Notificacion::ENVIO_ERROR)
        ->and(Notificacion::where('canal', Notificacion::CANAL_PLATAFORMA)->sole()->estado_envio)->toBe(Notificacion::ENVIO_ENVIADO);

    Exceptions::assertReported(fn (TransportException $error) => $error->getMessage()
        === 'Microsoft Graph no aceptó el correo (HTTP 403, ErrorAccessDenied): Access is denied. Check credentials and try again. [request-id: peticion-de-prueba]');
});

test('si Entra ID no entrega el permiso, el correo falla con su motivo y no llega a Graph', function () {
    encenderCorreoGraph();
    Http::fake([
        'login.microsoftonline.com/*' => Http::response([
            'error' => 'invalid_client',
            'error_description' => 'AADSTS7000222: The provided client secret keys are expired.',
        ], 401),
    ]);

    expect(fn () => enviarCorreoDePrueba())->toThrow(
        TransportException::class,
        'Microsoft Entra ID no entregó el permiso para enviar correo (HTTP 401, invalid_client): AADSTS7000222: The provided client secret keys are expired.',
    );

    expect(peticionesA('graph.microsoft.com'))->toBeEmpty();
});

test('sin conexión con Microsoft, el correo falla como cualquier error de correo', function () {
    encenderCorreoGraph();
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn () => enviarCorreoDePrueba())->toThrow(TransportException::class, 'No se pudo conectar con Microsoft Entra ID');
});

test('lleva la copia, la copia oculta, la dirección de respuesta y los adjuntos, también las imágenes dentro del texto', function () {
    encenderCorreoGraph();
    microsoftAceptaElCorreo();

    Mail::send([], [], function (Message $correo) {
        $imagen = $correo->embedData('imagen-de-prueba', 'logo.png', 'image/png');

        $correo->to('estudiante@estudiante.ipss.cl')
            ->cc('coordinacion@ipss.cl')
            ->bcc('direccion@ipss.cl')
            ->replyTo('practicas@ipss.cl', 'Coordinación de prácticas')
            ->subject('Con adjuntos')
            ->html('<p>Hola</p><img src="'.$imagen.'">')
            ->attachData('contenido del archivo', 'ficha.pdf', ['mime' => 'application/pdf']);
    });

    $correo = peticionesA('graph.microsoft.com')->sole()['message'];
    [$imagen, $ficha] = $correo['attachments'];

    expect($correo['ccRecipients'])->toBe([['emailAddress' => ['address' => 'coordinacion@ipss.cl']]])
        ->and($correo['bccRecipients'])->toBe([['emailAddress' => ['address' => 'direccion@ipss.cl']]])
        ->and($correo['replyTo'])->toBe([['emailAddress' => ['address' => 'practicas@ipss.cl', 'name' => 'Coordinación de prácticas']]])
        ->and($ficha)->toBe([
            '@odata.type' => '#microsoft.graph.fileAttachment',
            'name' => 'ficha.pdf',
            'contentType' => 'application/pdf',
            'contentBytes' => base64_encode('contenido del archivo'),
        ])
        ->and($imagen['contentType'])->toBe('image/png')
        ->and($imagen['contentBytes'])->toBe(base64_encode('imagen-de-prueba'))
        ->and($imagen['isInline'])->toBeTrue()
        ->and($correo['body']['content'])->toContain('src="cid:'.$imagen['contentId'].'"');
});

test('sin los datos de la aplicación no se crea el transporte, y el mensaje dice qué falta', function () {
    encenderCorreoGraph();
    config(['mail.mailers.microsoft-graph.client_secret' => null]);

    expect(fn () => Mail::mailer('microsoft-graph'))->toThrow(InvalidArgumentException::class, 'MAIL_MICROSOFT_CLIENT_SECRET');
});

test('sgp:probar-correo envía un correo de prueba por Graph y lo confirma', function () {
    encenderCorreoGraph();
    microsoftAceptaElCorreo();

    $this->artisan('sgp:probar-correo', ['email' => 'soporte@ipss.cl'])
        ->expectsOutputToContain('Correo de prueba enviado a soporte@ipss.cl con «microsoft-graph».')
        ->assertSuccessful();

    $correo = peticionesA('graph.microsoft.com')->sole()['message'];

    expect($correo['subject'])->toBe('Correo de prueba - '.config('app.name'))
        ->and($correo['body']['contentType'])->toBe('Text')
        ->and($correo['toRecipients'])->toBe([['emailAddress' => ['address' => 'soporte@ipss.cl']]]);
});

test('sgp:probar-correo muestra el motivo que da Microsoft cuando el envío falla', function () {
    encenderCorreoGraph();
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['token_type' => 'Bearer', 'expires_in' => 3599, 'access_token' => 'token-de-prueba']),
        'graph.microsoft.com/*' => Http::response(['error' => ['code' => 'ErrorAccessDenied', 'message' => 'Access is denied. Check credentials and try again.']], 403),
    ]);

    $this->artisan('sgp:probar-correo', ['email' => 'soporte@ipss.cl'])
        ->expectsOutputToContain('No se pudo enviar con «microsoft-graph»: Microsoft Graph no aceptó el correo (HTTP 403, ErrorAccessDenied)')
        ->assertFailed();
});

test('sgp:probar-correo no intenta enviar a un correo que no es válido', function () {
    Http::fake();

    $this->artisan('sgp:probar-correo', ['email' => 'no-es-un-correo'])
        ->expectsOutputToContain('El correo «no-es-un-correo» no es válido.')
        ->assertFailed();

    Http::assertNothingSent();
});
