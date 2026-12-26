<?php

use App\Actions\SubirPlantilla;
use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\TipoDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Subir o reemplazar la plantilla descargable de un documento (app/Actions/SubirPlantilla;
| RF_11): archivo en el disco privado, nombre con que se descarga y bitácora.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));

    $this->subir = app(SubirPlantilla::class);
    $this->autor = coordinadorDe('Ingeniería en Informática');
    $this->ficha = TipoDocumento::where('codigo', 'ficha_inscripcion')->firstOrFail();
});

function archivoWord(string $nombre = 'Ficha 2026.docx'): UploadedFile
{
    return UploadedFile::fake()->create($nombre, 80, TipoDocumento::PLANTILLA_FORMATOS['docx']);
}

test('sube la primera plantilla de un documento', function () {
    $resultado = ($this->subir)($this->ficha, archivoWord(), $this->autor);

    $ficha = $this->ficha->fresh();

    expect($resultado)->toBe(['nombre' => 'Ficha 2026.docx', 'reemplazo' => false])
        ->and($ficha->plantilla_nombre)->toBe('Ficha 2026.docx')
        ->and($ficha->plantilla_ruta)->toMatch('#^plantillas/[A-Za-z0-9]{40}\.docx$#')
        ->and($ficha->plantilla_actualizada_por)->toEqual($this->autor->id)
        ->and($ficha->plantilla_actualizada_en->format('Y-m-d H:i'))->toBe('2026-10-15 10:00')
        ->and(BitacoraAuditoria::where('accion', 'subir_plantilla')->sole()->detalle)
        ->toBe(['tipo_documento' => 'ficha_inscripcion', 'antes' => null, 'despues' => 'Ficha 2026.docx']);

    Storage::disk(Documento::DISCO)->assertExists($ficha->plantilla_ruta);
});

test('al reemplazarla, borra el archivo anterior', function () {
    ($this->subir)($this->ficha, archivoWord('Ficha 2025.docx'), $this->autor);
    $anterior = $this->ficha->fresh()->plantilla_ruta;

    $resultado = ($this->subir)($this->ficha, UploadedFile::fake()->create('Ficha 2026.PDF', 50, 'application/pdf'), $this->autor);
    $actual = $this->ficha->fresh()->plantilla_ruta;

    expect($resultado)->toBe(['nombre' => 'Ficha 2026.pdf', 'reemplazo' => true])
        ->and($actual)->toEndWith('.pdf')
        ->and(Storage::disk(Documento::DISCO)->allFiles(TipoDocumento::PLANTILLA_CARPETA))->toBe([$actual])
        ->and(BitacoraAuditoria::where('accion', 'subir_plantilla')->orderByDesc('id')->first()->detalle)
        ->toBe(['tipo_documento' => 'ficha_inscripcion', 'antes' => 'Ficha 2025.docx', 'despues' => 'Ficha 2026.pdf']);

    Storage::disk(Documento::DISCO)->assertMissing($anterior);
});

test('se descarga con el nombre del archivo, sin caracteres que Windows no acepta', function (string $subido, string $descarga) {
    expect(($this->subir)($this->ficha, archivoWord($subido), $this->autor)['nombre'])->toBe($descarga);
})->with([
    'con caracteres prohibidos' => ['Ficha: "final" <v2>?.docx', 'Ficha final v2.docx'],
    'con puntos y espacios al final' => ['  Ficha...  .docx', 'Ficha.docx'],
    'sin nada que sirva' => ['???.docx', 'Ficha de inscripción.docx'],
    'muy largo' => [str_repeat('a', 200).'.docx', str_repeat('a', 150).'.docx'],
]);

test('si falla el paso extra del mismo cambio, borra el archivo nuevo y conserva la plantilla anterior', function () {
    ($this->subir)($this->ficha, archivoWord('Ficha 2025.docx'), $this->autor);
    $anterior = $this->ficha->fresh()->plantilla_ruta;

    expect(fn () => ($this->subir)($this->ficha, archivoWord('Ficha 2026.docx'), $this->autor, fn () => throw new RuntimeException('Falla el paso extra')))
        ->toThrow(RuntimeException::class, 'Falla el paso extra');

    expect($this->ficha->fresh()->plantilla_nombre)->toBe('Ficha 2025.docx')
        ->and(Storage::disk(Documento::DISCO)->allFiles(TipoDocumento::PLANTILLA_CARPETA))->toBe([$anterior]);
});

test('el paso extra corre dentro del cambio, con la fila del documento', function () {
    $recibida = null;

    ($this->subir)($this->ficha, archivoWord(), $this->autor, function (TipoDocumento $fila) use (&$recibida) {
        $recibida = $fila;
    });

    expect($recibida->is($this->ficha))->toBeTrue()
        ->and($recibida->plantilla_nombre)->toBe('Ficha 2026.docx');
});
