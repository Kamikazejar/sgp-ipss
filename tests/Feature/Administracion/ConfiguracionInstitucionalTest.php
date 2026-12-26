<?php

use App\Models\BitacoraAuditoria;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\Rol;
use Database\Seeders\ConfiguracionInstitucionalSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
| Configuración institucional: solo el administrador. Datos, logo, timbre y firmas de la
| carta de presentación, e instrucciones de EVA. Cada cambio queda en la bitácora.
*/

beforeEach(function () {
    $this->seed([RoleSeeder::class, ConfiguracionInstitucionalSeeder::class]);
    Storage::fake(Documento::DISCO);

    $this->admin = usuarioConRol(Rol::ADMINISTRADOR);
});

/** Lo que envía la pantalla: todos los textos (con los cambios) y, si hay, imágenes y casillas "Quitar". */
function guardarConfiguracion($quien, array $cambios = [], array $imagenes = [], array $quitar = []): TestResponse
{
    $valores = array_filter(
        ConfiguracionInstitucional::valores(),
        fn ($valor, $clave) => ConfiguracionInstitucional::CLAVES[$clave]['tipo'] === ConfiguracionInstitucional::TEXTO,
        ARRAY_FILTER_USE_BOTH,
    );

    return test()->actingAs($quien)->put(route('admin.settings.update'), array_filter([
        'valores' => array_merge($valores, $cambios),
        'imagenes' => $imagenes,
        'quitar' => $quitar,
    ]));
}

function imagenPng(string $nombre = 'logo.png', int $kb = 40): UploadedFile
{
    return UploadedFile::fake()->create($nombre, $kb, 'image/png');
}

test('solo el administrador entra a la configuración institucional', function () {
    $this->get(route('admin.settings.edit'))->assertRedirect(route('login'));

    foreach ([Rol::DIRECTOR, Rol::COORDINADOR, Rol::ESTUDIANTE] as $rol) {
        $this->actingAs(usuarioConRol($rol))->get(route('admin.settings.edit'))->assertForbidden();
        guardarConfiguracion(usuarioConRol($rol), ['ciudad' => 'Temuco'])->assertForbidden();
    }

    expect(ConfiguracionInstitucional::valor('ciudad'))->toBe('Santiago');
});

test('muestra los textos por defecto de la carta y avisa lo que falta para emitirla completa', function () {
    $this->actingAs($this->admin)
        ->get(route('admin.settings.edit'))
        ->assertOk()
        ->assertSeeInOrder(['Institución', 'Firmas de la carta', 'Segunda firma (opcional)', 'Carta de presentación', 'EVA'])
        ->assertSee('value="Instituto Profesional San Sebastián"', false)
        ->assertSee('Solicita Práctica Profesional Decreto Nº 54')
        ->assertSee('Para que la carta de presentación salga completa, falta el logo, el nombre de quien firma y la firma.');
});

test('el menú y el panel llevan a la configuración solo al administrador', function () {
    $this->actingAs($this->admin)->get(route('staff.dashboard'))
        ->assertSee(route('admin.settings.edit'), false)
        ->assertSee('Configuración institucional');

    $this->actingAs(usuarioConRol(Rol::DIRECTOR))->get(route('staff.dashboard'))
        ->assertDontSee('Configuración institucional');
});

test('guarda los textos y deja en la bitácora el valor anterior y el nuevo', function () {
    guardarConfiguracion($this->admin, [
        'firmante_1_nombre' => 'María Pérez Soto',
        'ciudad' => 'Concepción',
        'rut_institucion' => '76.123.456-0',
        'eva_url' => 'https://eva.ipss.cl',
        'carta_distribucion' => "Rectoría.\r\nSecretaría Académica.",
    ])->assertRedirect(route('admin.settings.edit'))
        ->assertSessionHas('configuracion_resultado.titulo', 'Configuración guardada.');

    expect(ConfiguracionInstitucional::valores())
        ->firmante_1_nombre->toBe('María Pérez Soto')
        ->ciudad->toBe('Concepción')
        ->rut_institucion->toBe('76123456-0')
        ->eva_url->toBe('https://eva.ipss.cl')
        ->carta_distribucion->toBe("Rectoría.\nSecretaría Académica.");

    $ciudad = BitacoraAuditoria::where('accion', 'editar_configuracion')->get()
        ->firstWhere('detalle.clave', 'ciudad');

    expect($ciudad->detalle)->toBe(['clave' => 'ciudad', 'antes' => 'Santiago', 'despues' => 'Concepción'])
        ->and($ciudad->usuario_id)->toBe($this->admin->id)
        ->and(BitacoraAuditoria::where('accion', 'editar_configuracion')->count())->toBe(5);

    $this->get(route('admin.settings.edit'))
        ->assertSeeInOrder(['Configuración guardada.', 'Institución: Ciudad (para la fecha de la carta)']);
});

test('sin cambios, no escribe nada en la bitácora', function () {
    guardarConfiguracion($this->admin)
        ->assertSessionHas('configuracion_resultado.titulo', 'No había cambios que guardar.');

    expect(BitacoraAuditoria::count())->toBe(0);
});

test('valida los textos obligatorios, el RUT y la dirección de EVA', function () {
    guardarConfiguracion($this->admin, [
        'nombre_institucion' => '',
        'rut_institucion' => '76.123.456-1',
        'eva_url' => 'eva.ipss.cl',
    ])->assertSessionHasErrors([
        'valores.nombre_institucion' => 'Debes completar el campo Nombre de la institución.',
        'valores.rut_institucion' => 'El RUT de la institución no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.',
        'valores.eva_url' => 'El campo Dirección de EVA debe ser una dirección web completa (https://...).',
    ]);

    expect(ConfiguracionInstitucional::valor('nombre_institucion'))->toBe('Instituto Profesional San Sebastián');
});

test('sube una imagen al disco privado y la muestra incrustada, sin ruta pública', function () {
    guardarConfiguracion($this->admin, imagenes: ['logo' => imagenPng()])->assertSessionHasNoErrors();

    $ruta = ConfiguracionInstitucional::valor('logo');

    expect($ruta)->toStartWith('configuracion/')
        ->and(Storage::disk(Documento::DISCO)->exists($ruta))->toBeTrue()
        ->and(ConfiguracionInstitucional::imagen('logo'))->toStartWith('data:image/png;base64,')
        ->and(BitacoraAuditoria::sole()->detalle)->toBe(['clave' => 'logo', 'imagen' => 'subida']);

    $this->get(route('admin.settings.edit'))
        ->assertSee('src="data:image/png;base64,', false)
        ->assertSee('Quitar esta imagen')
        ->assertDontSee($ruta);
});

test('reemplazar o quitar una imagen borra el archivo anterior', function () {
    guardarConfiguracion($this->admin, imagenes: ['firmante_1_firma' => imagenPng('firma.png')]);
    $primera = ConfiguracionInstitucional::valor('firmante_1_firma');

    guardarConfiguracion($this->admin, imagenes: ['firmante_1_firma' => imagenPng('firma-nueva.png')]);
    $segunda = ConfiguracionInstitucional::valor('firmante_1_firma');

    expect($segunda)->not->toBe($primera)
        ->and(Storage::disk(Documento::DISCO)->exists($primera))->toBeFalse()
        ->and(Storage::disk(Documento::DISCO)->exists($segunda))->toBeTrue();

    guardarConfiguracion($this->admin, quitar: ['firmante_1_firma' => '1']);

    expect(ConfiguracionInstitucional::valor('firmante_1_firma'))->toBeNull()
        ->and(Storage::disk(Documento::DISCO)->exists($segunda))->toBeFalse()
        ->and(BitacoraAuditoria::orderBy('id')->get()->pluck('detalle.imagen')->all())->toBe(['subida', 'reemplazada', 'quitada']);
});

test('solo acepta imágenes PNG o JPG de hasta 2 MB', function (UploadedFile $archivo, string $error) {
    guardarConfiguracion($this->admin, imagenes: ['logo' => $archivo])
        ->assertSessionHasErrors(['imagenes.logo' => $error]);

    expect(ConfiguracionInstitucional::valor('logo'))->toBeNull()
        ->and(Storage::disk(Documento::DISCO)->allFiles())->toBe([]);
})->with([
    'un PDF' => [fn () => UploadedFile::fake()->create('logo.pdf', 40, 'application/pdf'), 'El archivo de Logo debe ser una imagen PNG o JPG.'],
    'un SVG' => [fn () => UploadedFile::fake()->create('logo.svg', 40, 'image/svg+xml'), 'El archivo de Logo debe ser una imagen PNG o JPG.'],
    'más de 2 MB' => [fn () => imagenPng('logo.png', 2049), 'La imagen Logo no puede pesar más de 2 MB.'],
]);

test('volver a ejecutar el seeder no pisa lo que cambió el administrador', function () {
    guardarConfiguracion($this->admin, ['ciudad' => 'Valparaíso']);

    $this->seed(ConfiguracionInstitucionalSeeder::class);

    expect(ConfiguracionInstitucional::valor('ciudad'))->toBe('Valparaíso')
        ->and(ConfiguracionInstitucional::count())->toBe(count(ConfiguracionInstitucional::CLAVES));
});
