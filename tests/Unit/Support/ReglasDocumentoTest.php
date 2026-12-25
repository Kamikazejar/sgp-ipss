<?php

use App\Models\TipoDocumento;
use App\Support\ReglasDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/*
| Reglas de un documento que sube el estudiante (app/Support/ReglasDocumento; RF_03): la
| inscripción y la respuesta a las correcciones aceptan y rechazan exactamente lo mismo.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->ficha = TipoDocumento::where('codigo', 'ficha_inscripcion')->firstOrFail();
});

/** @return list<string> Los mensajes con que se rechaza el archivo. */
function erroresDelDocumento(TipoDocumento $tipo, mixed $archivo, string $presencia = 'required'): array
{
    $campo = 'documentos.'.$tipo->codigo;

    return Validator::make(
        ['documentos' => [$tipo->codigo => $archivo]],
        [$campo => ReglasDocumento::reglas($tipo, $presencia)],
        ReglasDocumento::mensajes($tipo, $campo),
        [$campo => ReglasDocumento::atributo($tipo)],
    )->errors()->get($campo);
}

test('un PDF dentro del límite de su tipo de documento es la única forma de pasar', function () {
    expect(ReglasDocumento::reglas($this->ficha, 'required'))->toBe(['required', 'file', 'extensions:pdf', 'mimes:pdf', 'max:10240'])
        ->and(ReglasDocumento::atributo($this->ficha))->toBe('el documento «Ficha de inscripción»')
        ->and(erroresDelDocumento($this->ficha, pdf('ficha.pdf', 10240)))->toBe([])
        // Si el documento es opcional, puede no venir.
        ->and(erroresDelDocumento($this->ficha, null, 'nullable'))->toBe([]);
});

test('rechaza lo que no es un PDF del tamaño permitido, nombrando el documento', function (Closure $archivo, array $mensajes) {
    expect(erroresDelDocumento($this->ficha, $archivo()))->toBe($mensajes);
})->with([
    'un Word' => [fn () => UploadedFile::fake()->create('ficha.docx', 50), ['El documento «Ficha de inscripción» debe ser un archivo PDF.']],
    'un PDF de más de 10 MB' => [fn () => pdf('ficha.pdf', 10241), ['El documento «Ficha de inscripción» no puede superar los 10 MB.']],
    'un texto en lugar de un archivo' => [fn () => 'ficha.pdf', [
        'El documento «Ficha de inscripción» no se pudo cargar. Inténtalo de nuevo.',
        'El documento «Ficha de inscripción» debe ser un archivo PDF.',
    ]],
    // El servidor cortó la subida (límite de PHP) antes de que llegara a la aplicación.
    'una subida cortada' => [
        fn () => new UploadedFile(pdf('ficha.pdf')->getRealPath(), 'ficha.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true),
        ['El documento «Ficha de inscripción» no se pudo cargar. Verifica que sea un PDF de máximo 10 MB e inténtalo de nuevo.'],
    ],
]);

test('el límite en MB de los mensajes sale del tipo de documento', function (int $kilobytes, int $megas) {
    $tipo = new TipoDocumento(['nombre' => 'Certificado', 'extension_permitida' => 'pdf', 'tamano_max_kb' => $kilobytes]);

    expect(ReglasDocumento::megas($tipo))->toBe($megas)
        ->and(ReglasDocumento::mensajes($tipo, 'documentos.certificado')['documentos.certificado.max'])->toBe(":Attribute no puede superar los {$megas} MB.");
})->with([
    '10 MB' => [10240, 10],
    '5 MB' => [5120, 5],
    '1,5 MB se redondea a 2' => [1536, 2],
    'medio MB se redondea a 1' => [512, 1],
]);
