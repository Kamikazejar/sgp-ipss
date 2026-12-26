<?php

use App\Actions\EmitirCartaPresentacion;
use App\Actions\SubirPlantilla;
use App\Models\AdjuntoObservacion;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Observacion;
use App\Models\Solicitud;
use App\Models\TipoDocumento;
use App\Support\DescargaDocumento;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
| Entrega de archivos de una solicitud ya autorizada (app/Support/DescargaDocumento; RNF de
| confidencialidad): solo los de esa solicitud, siempre como descarga, y la carta aislada.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    $this->solicitud = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    $this->ajena = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
});

function contenidoDescargado(StreamedResponse $respuesta): string
{
    ob_start();
    $respuesta->sendContent();

    return (string) ob_get_clean();
}

/** Emite la carta de presentación de la solicitud, como al aprobarla. */
function cartaEmitida(Solicitud $solicitud): Documento
{
    $rutas = [];

    return app(EmitirCartaPresentacion::class)($solicitud, coordinadorDe('Ingeniería en Informática'), 'Informática', $rutas)->documento;
}

test('entrega el documento de la solicitud como descarga, sin que el navegador adivine el tipo', function () {
    $documento = adjuntarDocumento($this->solicitud, nombre: 'Mi ficha.pdf');

    $respuesta = DescargaDocumento::responder($this->solicitud, $documento->id);

    expect($respuesta->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($respuesta->headers->get('Content-Disposition'))->toStartWith('attachment')->toContain('Mi ficha.pdf')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('no-store')->toContain('private')
        ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and(contenidoDescargado($respuesta))->toBe(Storage::disk(Documento::DISCO)->get($documento->ruta_almacenamiento));
});

test('no entrega por aquí un documento de otra solicitud ni la carta que arma la plataforma', function () {
    $deOtra = adjuntarDocumento($this->ajena);
    $carta = cartaEmitida($this->solicitud);

    expect(fn () => DescargaDocumento::responder($this->solicitud, $deOtra->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => DescargaDocumento::responder($this->solicitud, $carta->id))->toThrow(ModelNotFoundException::class);
});

test('si el archivo ya no está guardado, responde 404', function () {
    $documento = adjuntarDocumento($this->solicitud);
    Storage::disk(Documento::DISCO)->delete($documento->ruta_almacenamiento);

    expect(fn () => DescargaDocumento::responder($this->solicitud, $documento->id))->toThrow(NotFoundHttpException::class);
});

test('entrega el adjunto de una observación solo desde su solicitud', function () {
    $observacion = Observacion::create([
        'solicitud_id' => $this->solicitud->id,
        'usuario_id' => coordinadorDe('Ingeniería en Informática')->id,
        'tipo' => Observacion::TIPO_CORRECCION,
        'detalle' => 'Falta la firma del supervisor.',
    ]);
    $adjunto = AdjuntoObservacion::create([
        'observacion_id' => $observacion->id,
        'nombre_original' => 'ejemplo de firma.png',
        'ruta_almacenamiento' => Storage::disk(AdjuntoObservacion::DISCO)->putFile('observaciones/'.$this->solicitud->id, UploadedFile::fake()->create('firma.png', 2, 'image/png')),
        'mime_type' => 'image/png',
        'tamano_kb' => 2,
        'hash_sha256' => str_repeat('b', 64),
    ]);

    $respuesta = DescargaDocumento::adjunto($this->solicitud, $adjunto->id);

    expect($respuesta->headers->get('Content-Type'))->toBe('image/png')
        ->and($respuesta->headers->get('Content-Disposition'))->toStartWith('attachment')->toContain('ejemplo de firma.png')
        ->and(fn () => DescargaDocumento::adjunto($this->ajena, $adjunto->id))->toThrow(ModelNotFoundException::class);
});

test('entrega la plantilla de un documento solo si la tiene', function () {
    $ficha = TipoDocumento::where('codigo', 'ficha_inscripcion')->firstOrFail();

    expect(fn () => DescargaDocumento::plantilla($ficha))->toThrow(NotFoundHttpException::class);

    app(SubirPlantilla::class)($ficha, UploadedFile::fake()->create('Ficha 2026.docx', 20, TipoDocumento::PLANTILLA_FORMATOS['docx']), coordinadorDe('Ingeniería en Informática'));
    $respuesta = DescargaDocumento::plantilla($ficha->fresh());

    expect($respuesta->headers->get('Content-Type'))->toBe(TipoDocumento::PLANTILLA_FORMATOS['docx'])
        ->and($respuesta->headers->get('Content-Disposition'))->toStartWith('attachment')->toContain('Ficha 2026.docx');
});

test('muestra la carta en el navegador, aislada: sin acceso a la sesión ni a otros sitios', function () {
    expect(fn () => DescargaDocumento::carta($this->solicitud))->toThrow(NotFoundHttpException::class);

    $carta = cartaEmitida($this->solicitud);
    $respuesta = DescargaDocumento::carta($this->solicitud->fresh());

    expect($respuesta->getStatusCode())->toBe(200)
        ->and($respuesta->headers->get('Content-Type'))->toBe('text/html; charset=UTF-8')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('no-store')
        ->and($respuesta->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($respuesta->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'none'")->toContain('img-src data:')->toContain("form-action 'none'")
        ->toContain("frame-ancestors 'none'")->toEndWith('sandbox allow-scripts allow-modals')
        ->and($respuesta->getContent())->toBe(Storage::disk(Documento::DISCO)->get($carta->ruta_almacenamiento));

    Storage::disk(Documento::DISCO)->delete($carta->ruta_almacenamiento);

    expect(fn () => DescargaDocumento::carta($this->solicitud->fresh()))->toThrow(NotFoundHttpException::class);
});
