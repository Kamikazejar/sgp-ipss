<?php

use App\Actions\AgregarPlantilla;
use App\Actions\QuitarPlantilla;
use App\Actions\SubirPlantilla;
use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Modalidad;
use App\Models\TipoDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/*
| Quitar la plantilla de un documento (app/Actions/QuitarPlantilla; RF_11): el archivo se borra
| y un documento agregado desde «Plantillas» deja de pedirse en la inscripción.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    $this->quitar = app(QuitarPlantilla::class);
    $this->autor = coordinadorDe('Ingeniería en Informática');
});

test('quita la plantilla de un documento del formulario oficial, que se sigue pidiendo', function () {
    $ficha = TipoDocumento::where('codigo', 'ficha_inscripcion')->firstOrFail();
    app(SubirPlantilla::class)($ficha, UploadedFile::fake()->create('Ficha.docx', 80), $this->autor);
    $ruta = $ficha->fresh()->plantilla_ruta;

    expect(($this->quitar)($ficha, $this->autor))->toBe([])
        ->and($ficha->fresh()->only(['plantilla_ruta', 'plantilla_nombre']))->toBe(['plantilla_ruta' => null, 'plantilla_nombre' => null])
        ->and($ficha->modalidades()->count())->toBe(4)
        ->and(BitacoraAuditoria::where('accion', 'quitar_plantilla')->sole()->detalle)
        ->toBe(['tipo_documento' => 'ficha_inscripcion', 'antes' => 'Ficha.docx']);

    Storage::disk(Documento::DISCO)->assertMissing($ruta);
});

test('un documento agregado desde «Plantillas» deja de pedirse en sus modalidades', function () {
    $tipo = app(AgregarPlantilla::class)(
        'Carta de compromiso',
        UploadedFile::fake()->create('Carta.pdf', 40, 'application/pdf'),
        $this->autor,
        [Modalidad::EXPERIENCIA, Modalidad::CONVENCIONAL],
    )['tipo'];

    expect(($this->quitar)($tipo, $this->autor))->toBe([Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA])
        ->and($tipo->modalidades()->count())->toBe(0)
        ->and(BitacoraAuditoria::where('accion', 'quitar_plantilla')->sole()->detalle['deja_de_pedirse_en'])
        ->toBe([Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA])
        ->and(Storage::disk(Documento::DISCO)->allFiles(TipoDocumento::PLANTILLA_CARPETA))->toBe([]);
});

test('un documento agregado que no se pedía en ninguna modalidad solo pierde su plantilla', function () {
    $tipo = app(AgregarPlantilla::class)('Guía de la práctica', UploadedFile::fake()->create('Guia.pdf', 40, 'application/pdf'), $this->autor)['tipo'];

    expect(($this->quitar)($tipo, $this->autor))->toBe([])
        ->and(BitacoraAuditoria::where('accion', 'quitar_plantilla')->sole()->detalle)->not->toHaveKey('deja_de_pedirse_en');
});

test('si el documento ya no tenía plantilla, no hace nada', function () {
    $rtm = TipoDocumento::where('codigo', 'rtm_inicial')->firstOrFail();

    expect(($this->quitar)($rtm, $this->autor))->toBeNull()
        ->and(BitacoraAuditoria::count())->toBe(0);
});
