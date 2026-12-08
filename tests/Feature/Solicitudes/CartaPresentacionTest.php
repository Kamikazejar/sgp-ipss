<?php

use App\Actions\EmitirCartaPresentacion;
use App\Models\BitacoraAuditoria;
use App\Models\ConfiguracionInstitucional;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\Rol;
use App\Models\SeguroEscolar;
use App\Models\Solicitud;
use App\Models\TipoDocumento;
use App\Notifications\SolicitudRevisada;
use App\Rules\RutChileno;
use Database\Seeders\ConfiguracionInstitucionalSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/*
| RF_14 y HU-04, escenario 1: al aprobar una práctica convencional se emite la carta de
| presentación con la constancia del seguro escolar (formato «SEGURO ESCOLAR - IPSS»). Queda
| guardada tal como se emitió; la ven el estudiante y los revisores a cargo, para imprimirla.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    test()->seed(ConfiguracionInstitucionalSeeder::class);
    Storage::fake(Documento::DISCO);
    Notification::fake();
    test()->travelTo(now()->setDate(2026, 12, 8)->setTime(11, 30));

    $this->revisor = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática');
});

/** Una convencional en revisión, con su empresa (cada una con su RUT) y las 360 horas. */
function convencionalEnRevision(string $empresa = 'Servicios Andinos SpA'): Solicitud
{
    $cuerpo = (string) fake()->unique()->numberBetween(70000000, 79999999);
    $solicitud = crearSolicitud(crearEstudiante(), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    $solicitud->update([
        'centro_practica_id' => empresaRegistrada([
            'razon_social' => $empresa,
            'rut_empresa' => $cuerpo.'-'.RutChileno::digitoVerificador($cuerpo),
        ])->id,
        'horas_comprometidas' => 360,
    ]);

    return $solicitud;
}

/** Aprueba desde la ventana: por defecto, con el área y la casilla de datos revisados. */
function aprobarSolicitud(Solicitud $solicitud, array $datos = ['area' => 'Informática', 'datos_revisados' => '1'])
{
    return test()->actingAs(test()->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->post(route('staff.practices.approve', $solicitud), $datos);
}

function configurarInstitucion(string $clave, ?string $valor): void
{
    ConfiguracionInstitucional::where('clave', $clave)->update(['valor' => $valor]);
}

/** Lo que se guardó en el disco para la carta de la solicitud. */
function cartaGuardada(Solicitud $solicitud): string
{
    return Storage::disk(Documento::DISCO)->get($solicitud->fresh()->seguroEscolar->documento->ruta_almacenamiento);
}

/** El HTML con los espacios y saltos de línea juntados (los párrafos de la plantilla ocupan varias líneas). */
function textoUnido(string $html): string
{
    return preg_replace('/\s+/u', ' ', $html);
}

/** Cada texto (escapado como en la página) aparece en el HTML, en ese orden. */
function apareceEnOrden(string $html, array $textos): void
{
    $html = textoUnido($html);
    $desde = 0;

    foreach ($textos as $texto) {
        $posicion = strpos($html, e($texto), $desde);

        expect($posicion)->not->toBeFalse("No aparece, o no en ese orden: {$texto}");

        $desde = $posicion + strlen(e($texto));
    }
}

test('aprobar una convencional emite la carta con su número, su documento y el seguro', function () {
    $solicitud = convencionalEnRevision();

    aprobarSolicitud($solicitud)->assertSessionHas('revision_resultado.mensaje',
        'La solicitud quedó «Aprobada» y se emitió la carta de presentación N.º 001/2026, con el seguro escolar.');

    $seguro = SeguroEscolar::sole();
    $documento = $seguro->documento;
    $html = cartaGuardada($solicitud);

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA)
        ->and($seguro->solicitud_id)->toBe($solicitud->id)
        ->and($seguro->numero_carta)->toBe('001/2026')
        ->and($seguro->emitido_en->format('Y-m-d H:i'))->toBe('2026-12-08 11:30')
        ->and($seguro->estado_envio)->toBe(SeguroEscolar::ENVIO_PENDIENTE)
        ->and($documento->tipo_documento_id)->toBe(TipoDocumento::cartaPresentacion()->id)
        ->and($documento->subido_por)->toBeNull()
        ->and($documento->mime_type)->toBe('text/html')
        ->and($documento->nombre_original)->toBe('Carta de presentación 001-2026.html')
        ->and($documento->ruta_almacenamiento)->toBe("cartas/{$solicitud->id}/carta-001-2026.html")
        ->and($documento->hash_sha256)->toBe(hash('sha256', $html))
        ->and(BitacoraAuditoria::where('accion', 'emitir_carta_presentacion')->sole()->detalle)
        ->toBe(['folio' => $solicitud->folio, 'numero_carta' => '001/2026', 'area' => 'Informática']);
});

test('el aviso de aprobación dice que la carta está disponible', function () {
    $solicitud = convencionalEnRevision();

    aprobarSolicitud($solicitud);

    $mensaje = 'Ya está disponible tu carta de presentación N.º 001/2026, que deja constancia de que tu práctica '
        .'está cubierta por el seguro escolar. Ingresa a tu solicitud para imprimirla y entregarla en Servicios Andinos SpA.';

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => str_contains($aviso->mensaje(), $mensaje));

    expect(Notificacion::where('canal', Notificacion::CANAL_PLATAFORMA)->sole()->mensaje)->toContain($mensaje);
});

test('el número es correlativo dentro del año y parte de nuevo el año siguiente', function () {
    aprobarSolicitud(convencionalEnRevision('Empresa Uno'));
    aprobarSolicitud(convencionalEnRevision('Empresa Dos'));

    $this->travelTo(now()->setDate(2027, 1, 4));
    aprobarSolicitud(convencionalEnRevision('Empresa Tres'));

    expect(SeguroEscolar::orderBy('id')->pluck('numero_carta')->all())->toBe(['001/2026', '002/2026', '001/2027']);
});

test('las convalidaciones y la clínica no emiten carta (ni piden área ni casilla)', function (string $modalidad) {
    $solicitud = crearSolicitud(crearEstudiante(), $modalidad, Estado::EN_REVISION);

    aprobarSolicitud($solicitud, [])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('revision_resultado.mensaje', 'La solicitud quedó «Aprobada».');

    expect(estadoDe($solicitud))->toBe(Estado::APROBADA)
        ->and(SeguroEscolar::count())->toBe(0)
        ->and(Storage::disk(Documento::DISCO)->allFiles(EmitirCartaPresentacion::CARPETA))->toBe([]);

    Notification::assertSentTo($solicitud->estudiante->usuario, SolicitudRevisada::class,
        fn (SolicitudRevisada $aviso) => ! str_contains($aviso->mensaje(), 'carta de presentación'));
})->with([Modalidad::EXPERIENCIA, Modalidad::EMPRENDIMIENTO, Modalidad::CLINICA]);

test('la carta tiene el texto del documento, con los datos de la empresa, del estudiante y el área', function () {
    configurarInstitucion('firmante_1_nombre', 'María Pérez Soto');
    configurarInstitucion('rut_institucion', '71.234.567-8');
    Storage::disk(Documento::DISCO)->put('configuracion/logo.png', 'logo-de-prueba');
    configurarInstitucion('logo', 'configuracion/logo.png');

    $solicitud = convencionalEnRevision();
    $estudiante = $solicitud->estudiante;
    aprobarSolicitud($solicitud);

    $carta = $this->actingAs($estudiante->usuario)->get(route('student.practices.letter', $solicitud))->assertOk();

    apareceEnOrden($carta->getContent(), [
        'Imprimir o guardar como PDF',
        'data:image/png;base64,'.base64_encode('logo-de-prueba'),
        'Señores', 'Servicios Andinos SpA', 'PRESENTE', 'Estimados Señores:',
        'CARTA Nº001/2026',
        'MAT.:', 'Solicita Práctica Profesional Decreto Nº 54 Del 14.02.1990', 'Decreto Nº 2154 Del 05.11.200 Ministerio de Educación.',
        'Santiago, 8 de diciembre de 2026',
        'Me es grato presentar a ustedes al/a la Sr./Srta.', $estudiante->usuario->nombre_completo,
        ', Cédula de Identidad Nº', RutChileno::conPuntos($estudiante->rut),
        ', domiciliado/a en', $estudiante->direccion, 'comuna de', $estudiante->comuna->nombre,
        ', quien es alumno/a de la carrera de', 'Ingeniería en Informática.',
        'Por Reglamento Académico del Instituto Profesional San Sebastián, el/la alumno/a mencionado/a, debe cumplir con un período de Práctica Profesional de',
        '360 horas cronológicas', 'para optar al título de', 'Ingeniería en Informática',
        'Esta Práctica deberá ser realizada en el Área de Informática, y estará sujeta a los requerimientos de la Institución '
            .'en lo que a puntualidad, asistencia y presentación personal se refiere. Se deja expresa constancia que la '
            .'realización de la Práctica Profesional está cubierta por el Seguro Escolar, según lo establecido en el Art. 3, '
            .'Ley Nº16.744 regulado por el D.S. 313, art. 1; publicado el 12 de mayo de 1973 en el Diario Oficial.',
        'El Director Académico de la Institución quien suscribe, agradecerá a usted otorgar las facilidades, para que el/la '
            .'alumno/a en referencia pueda realizar la práctica profesional en su empresa, en el área de su especialidad.',
        'Sin otro particular, saluda atentamente a Uds.',
        'María Pérez Soto', 'Director de Carrera',
        'Distribución:', '-Rectoría.', '-Dirección de Desarrollo y Gestión Académica.', '-Dirección de Área Académica.', '-Secretaria Académica.',
        'Instituto Profesional San Sebastián · RUT 71.234.567-8', 'Solicitud N.º '.$solicitud->folio,
    ]);

    // Sin la imagen de la firma, queda la línea para firmarla a mano; sin segunda firma, una sola.
    expect(substr_count($carta->getContent(), 'class="firma"'))->toBe(1)
        ->and($carta->getContent())->not->toContain('alt="Firma"')
        ->and($carta->getContent())->not->toContain('alt="Timbre"');
});

test('el título intermedio y la segunda firma también salen en la carta', function () {
    configurarInstitucion('firmante_2_nombre', 'Juan Rojas');
    configurarInstitucion('firmante_2_cargo', 'Director Académico');

    $solicitud = convencionalEnRevision();
    $solicitud->update(['titulo_intermedio' => true]);
    aprobarSolicitud($solicitud);

    $html = textoUnido(cartaGuardada($solicitud));

    expect($html)->toContain('para optar al título intermedio de la carrera de <strong>Ingeniería en Informática</strong>')
        ->and(substr_count($html, 'class="firma"'))->toBe(2)
        ->and($html)->toContain('Juan Rojas')
        ->and($html)->toContain('<span class="cargo">Director Académico</span>');
});

test('la carta queda congelada aunque después cambien la configuración o el estudiante', function () {
    configurarInstitucion('firmante_1_nombre', 'María Pérez Soto');
    $solicitud = convencionalEnRevision();
    $nombre = $solicitud->estudiante->usuario->nombre_completo;
    aprobarSolicitud($solicitud);

    configurarInstitucion('firmante_1_nombre', 'Otra Persona');
    configurarInstitucion('ciudad', 'Concepción');
    $solicitud->estudiante->usuario->update(['nombre' => 'Cambiado']);

    $this->actingAs($this->revisor)->get(route('staff.practices.letter', $solicitud))
        ->assertOk()
        ->assertSee('María Pérez Soto')
        ->assertSee($nombre)
        ->assertSee('Santiago, 8 de diciembre de 2026')
        ->assertDontSee('Otra Persona')
        ->assertDontSee('Concepción');
});

test('la carta la ven el estudiante dueño y los revisores a cargo, aislada de la aplicación', function () {
    $solicitud = convencionalEnRevision();
    aprobarSolicitud($solicitud);

    $respuesta = $this->actingAs($solicitud->estudiante->usuario)->get(route('student.practices.letter', $solicitud))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($respuesta->headers->get('Content-Security-Policy'))
        ->toContain("default-src 'none'")
        ->toContain('sandbox allow-scripts allow-modals')
        ->and($respuesta->headers->get('Cache-Control'))->toContain('no-store');

    $this->actingAs($this->revisor)->get(route('staff.practices.letter', $solicitud))->assertOk();
    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))->get(route('staff.practices.letter', $solicitud))->assertOk();

    $this->actingAs(crearEstudiante()->usuario)->get(route('student.practices.letter', $solicitud))->assertNotFound();
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Contabilidad General'))->get(route('staff.practices.letter', $solicitud))->assertNotFound();
});

test('sin carta emitida, la ruta responde 404', function () {
    $solicitud = convencionalEnRevision();

    $this->actingAs($solicitud->estudiante->usuario)->get(route('student.practices.letter', $solicitud))->assertNotFound();
    $this->actingAs($this->revisor)->get(route('staff.practices.letter', $solicitud))->assertNotFound();
});

test('la solicitud muestra el recuadro de la carta y no la lista con los documentos adjuntos', function () {
    $solicitud = convencionalEnRevision();
    adjuntarDocumento($solicitud);
    aprobarSolicitud($solicitud);

    $carta = $solicitud->fresh()->seguroEscolar;

    $this->actingAs($solicitud->estudiante->usuario)->get(route('student.practices.show', $solicitud))
        ->assertSeeInOrder(['Carta de presentación N.º 001/2026', route('student.practices.letter', $solicitud), 'Información de la solicitud'], false)
        ->assertSee('entrégala en Servicios Andinos SpA')
        ->assertDontSee('Carta de presentación 001-2026.html');

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $solicitud))
        ->assertSee(route('staff.practices.letter', $solicitud), false)
        ->assertSee('Se emitió al aprobar la solicitud, el 08/12/2026.')
        ->assertDontSee('Carta de presentación 001-2026.html');

    // Tampoco se descarga como si fuera un documento subido.
    $this->actingAs($solicitud->estudiante->usuario)
        ->get(route('student.practices.documents.download', [$solicitud, $carta->documento_id]))
        ->assertNotFound();

    $this->actingAs($solicitud->estudiante->usuario)->get(route('student.practices.receipt', $solicitud))
        ->assertSee('ficha.pdf')
        ->assertDontSee('Carta de presentación 001-2026.html');
});

test('la ventana de aprobación de una convencional avisa de la carta y de lo que falta configurar', function () {
    $convencional = convencionalEnRevision();

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $convencional))
        ->assertSee('Al aprobar se emite la carta de presentación con el seguro escolar')
        ->assertSee('En «Configuración institucional» falta el logo, el nombre de quien firma y la firma');

    configurarInstitucion('firmante_1_nombre', 'María Pérez Soto');
    configurarInstitucion('logo', 'configuracion/logo.png');
    configurarInstitucion('firmante_1_firma', 'configuracion/firma.png');

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $convencional))
        ->assertSee('Al aprobar se emite la carta de presentación con el seguro escolar')
        ->assertDontSee('En «Configuración institucional» falta');

    $clinica = crearSolicitud(crearEstudiante(), Modalidad::CLINICA, Estado::EN_REVISION);

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $clinica))
        ->assertSee('¿Confirmas la aprobación de esta solicitud?')
        ->assertDontSee('Al aprobar se emite la carta')
        ->assertDontSee('name="datos_revisados"', false)
        ->assertDontSee('x-bind:disabled="! revisado"', false);
});

test('en la convencional, Aprobar se activa al marcar la casilla y la ventana muestra la frase del área', function () {
    $convencional = convencionalEnRevision();

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $convencional))
        ->assertSeeInOrder([
            'Área de la práctica (para la carta)',
            'name="area"',
            '«Esta Práctica deberá ser realizada en el Área de',
            '_________',
            'name="datos_revisados"',
            'He revisado todos los datos del estudiante, los cuales declaro que están correctos.',
            'disabled x-bind:disabled="! revisado"',
            'Aprobar',
        ], false);
});

test('sin marcar la casilla o sin el área, la convencional no se aprueba ni emite carta', function (array $datos, string $campo, string $mensaje) {
    $solicitud = convencionalEnRevision();

    aprobarSolicitud($solicitud, $datos)
        ->assertRedirect(route('staff.practices.show', $solicitud))
        ->assertSessionHasErrors([$campo => $mensaje]);

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(SeguroEscolar::count())->toBe(0);

    // La ventana se vuelve a abrir (show: true) con el error.
    $this->actingAs($this->revisor)
        ->from(route('staff.practices.show', $solicitud))
        ->followingRedirects()
        ->post(route('staff.practices.approve', $solicitud), $datos)
        ->assertSeeInOrder(['show: true', '¿Confirmas la aprobación de esta solicitud?', $mensaje], false);
})->with([
    'sin la casilla' => [['area' => 'Informática'], 'datos_revisados', 'Para aprobar, marca la casilla que declara que revisaste los datos del estudiante.'],
    'sin el área' => [['area' => '   ', 'datos_revisados' => '1'], 'area', 'Escribe el área en que se realizará la práctica: aparece en la carta.'],
    'solo «Área de»' => [['area' => 'Área de ', 'datos_revisados' => '1'], 'area', 'Escribe el área en que se realizará la práctica: aparece en la carta.'],
]);

test('el área queda recordada para la carrera y se propone en la próxima aprobación', function () {
    $primera = convencionalEnRevision('Empresa Uno');

    // Quien escribe «Área de …» no la deja repetida en la carta.
    aprobarSolicitud($primera, ['area' => '  Área de   Informática ', 'datos_revisados' => '1'])->assertSessionHasNoErrors();

    expect(textoUnido(cartaGuardada($primera)))->toContain('realizada en el Área de Informática, y estará')
        ->and(ConfiguracionInstitucional::valor('carta_area_carrera_'.$primera->estudiante->carrera->codigo))->toBe('Informática');

    $segunda = convencionalEnRevision('Empresa Dos');

    $this->actingAs($this->revisor)->get(route('staff.practices.show', $segunda))
        ->assertSee('value="Informática"', false)
        ->assertSeeInOrder(['realizada en el Área de', 'Informática</strong>'], false);

    // Otra carrera no la hereda.
    $otraCarrera = crearSolicitud(crearEstudiante('Técnico en Logística'), Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    $logistica = funcionarioDe(Rol::DIRECTOR, 'Técnico en Logística');

    $this->actingAs($logistica)->get(route('staff.practices.show', $otraCarrera))
        ->assertSee('value=""', false);
});

test('si falla la emisión, la solicitud no se aprueba y no queda el archivo', function () {
    $solicitud = convencionalEnRevision();
    SeguroEscolar::creating(fn () => throw new RuntimeException('Falla simulada'));

    $this->withoutExceptionHandling();

    expect(fn () => aprobarSolicitud($solicitud))->toThrow(RuntimeException::class, 'Falla simulada');

    expect(estadoDe($solicitud))->toBe(Estado::EN_REVISION)
        ->and(Documento::count())->toBe(0)
        ->and(Storage::disk(Documento::DISCO)->allFiles(EmitirCartaPresentacion::CARPETA))->toBe([]);

    Notification::assertNothingSent();
});

test('el RUT se escribe con puntos en la carta', function () {
    expect(RutChileno::conPuntos('12345678-5'))->toBe('12.345.678-5')
        ->and(RutChileno::conPuntos('9876543-k'))->toBe('9.876.543-K')
        ->and(RutChileno::conPuntos('sin-formato'))->toBe('sin-formato');
});
