<?php

use App\Actions\AgregarPlantilla;
use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Modalidad;
use App\Models\TipoDocumento;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/*
| «Agregar otra plantilla» (app/Actions/AgregarPlantilla; RF_11): plantilla de un documento del
| formulario oficial, o de uno nuevo que se pide en las modalidades marcadas, sin tocar el código.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    $this->agregar = app(AgregarPlantilla::class);
    $this->autor = coordinadorDe('Ingeniería en Informática');
});

function plantillaPdf(string $nombre = 'Plantilla.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($nombre, 40, 'application/pdf');
}

/** Cómo lo pide cada modalidad: código => [obligatorio, orden, instrucciones]. */
function comoSePide(TipoDocumento $tipo): array
{
    return DB::table('modalidad_tipo_documento')
        ->join('modalidades', 'modalidades.id', '=', 'modalidad_tipo_documento.modalidad_id')
        ->where('tipo_documento_id', $tipo->id)
        ->orderBy('modalidades.id')
        ->get()
        ->mapWithKeys(fn ($fila) => [$fila->codigo => [(bool) $fila->obligatorio, (int) $fila->orden, $fila->instrucciones]])
        ->all();
}

test('un documento nuevo se crea, se pide al final de cada modalidad marcada y lleva su plantilla', function () {
    $resultado = ($this->agregar)(
        'Carta de compromiso',
        plantillaPdf('Carta de compromiso.pdf'),
        $this->autor,
        [Modalidad::EXPERIENCIA, Modalidad::CONVENCIONAL],
        obligatorio: true,
        instrucciones: 'Fírmala antes de subirla.',
    );

    $tipo = $resultado['tipo'];

    expect($tipo->only(['codigo', 'nombre', 'extension_permitida', 'tamano_max_kb', 'generado_por_sistema']))->toBe([
        'codigo' => 'carta_de_compromiso',
        'nombre' => 'Carta de compromiso',
        'extension_permitida' => 'pdf',
        'tamano_max_kb' => TipoDocumento::PLANTILLA_MAX_KB,
        'generado_por_sistema' => false,
    ])
        ->and($resultado['nombre'])->toBe('Carta de compromiso.pdf')
        ->and($resultado['pedidoEn']->pluck('codigo')->all())->toBe([Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA])
        // La convencional pedía un documento (orden 1) y la experiencia tres (hasta el orden 3).
        ->and(comoSePide($tipo))->toBe([
            Modalidad::CONVENCIONAL => [true, 2, 'Fírmala antes de subirla.'],
            Modalidad::EXPERIENCIA => [true, 4, 'Fírmala antes de subirla.'],
        ])
        ->and(BitacoraAuditoria::orderBy('id')->pluck('accion')->all())->toBe(['crear_tipo_documento', 'subir_plantilla', 'pedir_documento'])
        ->and(BitacoraAuditoria::where('accion', 'pedir_documento')->sole()->detalle)->toBe([
            'tipo_documento' => 'carta_de_compromiso',
            'modalidades' => [Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA],
            'obligatorio' => true,
        ]);

    Storage::disk(Documento::DISCO)->assertExists($tipo->fresh()->plantilla_ruta);
});

test('un documento nuevo sin modalidades solo se descarga: no se pide en la inscripción', function () {
    $resultado = ($this->agregar)('Guía de la práctica', plantillaPdf(), $this->autor);

    expect($resultado['pedidoEn'])->toBeEmpty()
        ->and(comoSePide($resultado['tipo']))->toBe([])
        ->and(BitacoraAuditoria::where('accion', 'pedir_documento')->count())->toBe(0)
        ->and($resultado['tipo']->fresh()->tienePlantilla())->toBeTrue();
});

test('a un documento del formulario oficial solo le pone la plantilla: no cambia qué modalidades lo piden', function () {
    $certificado = TipoDocumento::where('codigo', 'cert_antiguedad')->firstOrFail();
    $antes = comoSePide($certificado);

    $resultado = ($this->agregar)($certificado, plantillaPdf('Certificado.pdf'), $this->autor, [Modalidad::CLINICA], obligatorio: false);

    expect($resultado['tipo']->is($certificado))->toBeTrue()
        ->and($resultado['pedidoEn'])->toBeEmpty()
        ->and(comoSePide($certificado))->toBe($antes)
        ->and(array_keys($antes))->toBe([Modalidad::EXPERIENCIA])
        ->and($certificado->fresh()->plantilla_nombre)->toBe('Certificado.pdf');
});

test('reutiliza el documento quitado antes con el mismo nombre, sin importar mayúsculas', function () {
    $quitado = TipoDocumento::create([
        'codigo' => 'carta_de_compromiso',
        'nombre' => 'Carta de compromiso',
        'extension_permitida' => 'pdf',
        'tamano_max_kb' => TipoDocumento::PLANTILLA_MAX_KB,
        'generado_por_sistema' => false,
    ]);

    $resultado = ($this->agregar)('CARTA DE COMPROMISO', plantillaPdf(), $this->autor, [Modalidad::CLINICA]);

    expect($resultado['tipo']->is($quitado))->toBeTrue()
        ->and(TipoDocumento::where('codigo', 'like', 'carta_de_compromiso%')->count())->toBe(1)
        ->and(BitacoraAuditoria::where('accion', 'crear_tipo_documento')->count())->toBe(0)
        ->and(comoSePide($quitado))->toBe([Modalidad::CLINICA => [true, 2, null]]);
});

test('el código del documento nuevo no repite uno que ya existe y nunca queda vacío', function () {
    TipoDocumento::create([
        'codigo' => 'certificado_de_notas',
        'nombre' => 'Certificado de notas (antiguo)',
        'extension_permitida' => 'pdf',
        'tamano_max_kb' => TipoDocumento::PLANTILLA_MAX_KB,
        'generado_por_sistema' => false,
    ]);

    $repetido = ($this->agregar)('Certificado de notas', plantillaPdf(), $this->autor)['tipo'];
    $sinLetras = ($this->agregar)('¿¿??', plantillaPdf(), $this->autor)['tipo'];
    $largo = ($this->agregar)(str_repeat('Documento muy largo ', 5), plantillaPdf(), $this->autor)['tipo'];

    expect($repetido->codigo)->toBe('certificado_de_notas_2')
        ->and($sinLetras->codigo)->toBe('documento')
        ->and(mb_strlen($largo->codigo))->toBe(50);
});
