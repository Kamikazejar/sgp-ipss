<?php

use App\Actions\EmitirCartaPresentacion;
use App\Models\BitacoraAuditoria;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\SeguroEscolar;
use App\Models\Solicitud;
use App\Models\TipoDocumento;
use Illuminate\Support\Facades\Storage;

/*
| Carta de presentación con el seguro escolar (app/Actions/EmitirCartaPresentacion; RF_14,
| HU-04 E1): número correlativo por año, página guardada en el disco privado y datos de
| «Configuración institucional».
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));

    $this->emitir = app(EmitirCartaPresentacion::class);
    $this->aprobador = coordinadorDe('Ingeniería en Informática');
});

function convencionalParaCarta(): Solicitud
{
    return crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
}

function configurarCarta(array $valores): void
{
    foreach ($valores as $clave => $valor) {
        ConfiguracionInstitucional::create(['clave' => $clave, 'valor' => $valor, 'tipo_valor' => ConfiguracionInstitucional::TEXTO]);
    }
}

test('deja el área sin «Área de» ni espacios de más: la carta ya lo dice', function (?string $escrita, string $limpia) {
    expect(EmitirCartaPresentacion::limpiarArea($escrita))->toBe($limpia);
})->with([
    'con «Área de»' => ['Área de Informática', 'Informática'],
    'con «el área de» en minúsculas' => ['el área de soporte TI', 'soporte TI'],
    'en mayúsculas y sin tilde' => ['AREA DE   Redes', 'Redes'],
    'con espacios' => ['   Desarrollo   web  ', 'Desarrollo web'],
    'solo «Área de»' => ['Área de', ''],
    'otra palabra que empieza igual' => ['Áreas verdes', 'Áreas verdes'],
    'sin área' => [null, ''],
]);

test('emite la carta: la guarda, la registra como documento y como seguro escolar, y recuerda el área', function () {
    $solicitud = convencionalParaCarta();
    $rutas = [];

    $seguro = ($this->emitir)($solicitud, $this->aprobador, 'Área de Informática', $rutas);

    $ruta = 'cartas/'.$solicitud->id.'/carta-001-2026.html';
    $documento = Documento::findOrFail($seguro->documento_id);
    $html = Storage::disk(Documento::DISCO)->get($ruta);

    expect($rutas)->toBe([$ruta])
        ->and($seguro->numero_carta)->toBe('001/2026')
        ->and($seguro->estado_envio)->toBe(SeguroEscolar::ENVIO_PENDIENTE)
        ->and($seguro->emitido_en->format('Y-m-d H:i'))->toBe('2026-10-15 10:00')
        ->and($solicitud->seguroEscolar->is($seguro))->toBeTrue()
        ->and($documento->only(['tipo_documento_id', 'subido_por', 'nombre_original', 'ruta_almacenamiento', 'mime_type', 'estado_revision']))->toBe([
            'tipo_documento_id' => TipoDocumento::cartaPresentacion()->id,
            'subido_por' => null,
            'nombre_original' => 'Carta de presentación 001-2026.html',
            'ruta_almacenamiento' => $ruta,
            'mime_type' => 'text/html',
            'estado_revision' => 'aprobado',
        ])
        ->and($documento->hash_sha256)->toBe(hash('sha256', $html))
        ->and(BitacoraAuditoria::where('accion', 'emitir_carta_presentacion')->sole()->detalle)
        ->toBe(['folio' => $solicitud->folio, 'numero_carta' => '001/2026', 'area' => 'Informática'])
        ->and(ConfiguracionInstitucional::areaDeCarrera($solicitud->estudiante->carrera))->toBe('Informática');

    // Sin configuración, la carta usa el nombre del instituto y la ciudad por defecto.
    expect($html)->toContain('CARTA Nº001/2026')
        ->toContain('Santiago, 15 de octubre de 2026')
        ->toContain('realizada en el Área de Informática')
        ->toContain('<strong>Instituto Profesional San Sebastián</strong>')
        ->toContain('class="final"');
});

test('el número es correlativo dentro del año y vuelve a 001 en el año siguiente', function () {
    $rutas = [];
    $primera = ($this->emitir)(convencionalParaCarta(), $this->aprobador, 'Informática', $rutas);
    $segunda = ($this->emitir)(convencionalParaCarta(), $this->aprobador, 'Informática', $rutas);

    // Una carta antigua con un número alto: la siguiente sigue desde ese.
    SeguroEscolar::whereKey($segunda->id)->update(['numero_carta' => '041/2026']);
    $tercera = ($this->emitir)(convencionalParaCarta(), $this->aprobador, 'Informática', $rutas);

    $this->travelTo(now()->setDate(2027, 1, 4));
    $delAnioSiguiente = ($this->emitir)(convencionalParaCarta(), $this->aprobador, 'Informática', $rutas);

    expect([$primera->numero_carta, $segunda->numero_carta, $tercera->numero_carta, $delAnioSiguiente->numero_carta])
        ->toBe(['001/2026', '002/2026', '042/2026', '001/2027'])
        ->and($rutas)->toHaveCount(4);
});

test('la carta lleva los datos y las imágenes de «Configuración institucional»', function () {
    configurarCarta([
        'nombre_institucion' => 'Instituto de Prueba',
        'rut_institucion' => '70.000.000-0',
        'ciudad' => 'Concepción',
        'carta_materia' => "Presenta alumno en práctica\n\n  Solicita seguro escolar  ",
        'carta_distribucion' => "-Rectoría.\n– Dirección de carrera\n\nArchivo",
        'firmante_1_nombre' => 'Rodrigo Valenzuela Reyes',
        'firmante_1_cargo' => 'Director de carrera',
        'firmante_2_cargo' => 'Coordinación académica',
    ]);
    Storage::disk(Documento::DISCO)->put('configuracion/logo.png', 'imagen-png');
    Storage::disk(Documento::DISCO)->put('configuracion/timbre.jpg', 'imagen-jpg');
    ConfiguracionInstitucional::create(['clave' => 'logo', 'valor' => 'configuracion/logo.png', 'tipo_valor' => ConfiguracionInstitucional::IMAGEN]);
    ConfiguracionInstitucional::create(['clave' => 'timbre', 'valor' => 'configuracion/timbre.jpg', 'tipo_valor' => ConfiguracionInstitucional::IMAGEN]);

    $rutas = [];
    ($this->emitir)(convencionalParaCarta(), $this->aprobador, 'Informática', $rutas);
    $html = Storage::disk(Documento::DISCO)->get($rutas[0]);

    expect($html)->toContain('Concepción, 15 de octubre de 2026')
        ->toContain('Por Reglamento Académico del Instituto de Prueba')
        ->toContain('RUT 70.000.000-0')
        ->toContain('Presenta alumno en práctica<br>')
        ->toContain('Solicita seguro escolar')
        ->toContain('<li>-Rectoría.</li>')
        ->toContain('<li>-Dirección de carrera</li>')
        ->toContain('<li>-Archivo</li>')
        ->toContain('Rodrigo Valenzuela Reyes')
        ->toContain('Coordinación académica')
        ->toContain('class="final dos-firmas"')
        ->toContain('src="data:image/png;base64,'.base64_encode('imagen-png').'"')
        ->toContain('src="data:image/jpeg;base64,'.base64_encode('imagen-jpg').'"')
        ->not->toContain('<li>--');
});

test('sin un área válida no emite la carta', function (string $area) {
    $solicitud = convencionalParaCarta();
    $rutas = [];

    expect(errorDeValidacion('area', fn () => ($this->emitir)($solicitud, $this->aprobador, $area, $rutas)))
        ->toBe('Escribe el área en que se realizará la práctica (hasta 100 caracteres): aparece en la carta.')
        ->and($rutas)->toBe([])
        ->and(SeguroEscolar::count())->toBe(0);
})->with([
    'vacía' => '',
    'solo «Área de»' => 'Área de',
    'de más de 100 caracteres' => str_repeat('a', 101),
]);

test('si no puede guardar la página, avisa que la solicitud no se aprobó', function () {
    $solicitud = convencionalParaCarta();
    $disco = Mockery::mock();
    $disco->shouldReceive('put')->once()->andReturnFalse();
    Storage::shouldReceive('disk')->with(Documento::DISCO)->andReturn($disco);
    $rutas = [];

    expect(errorDeValidacion('estado', fn () => ($this->emitir)($solicitud, $this->aprobador, 'Informática', $rutas)))
        ->toBe('No fue posible emitir la carta de presentación, así que la solicitud no se aprobó. Inténtalo de nuevo.')
        ->and($rutas)->toBe([])
        ->and(SeguroEscolar::count())->toBe(0);
});
