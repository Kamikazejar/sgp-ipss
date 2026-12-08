<?php

use App\Models\BitacoraAuditoria;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\Usuario;
use Database\Seeders\TipoDocumentoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
| Plantillas descargables: las sube, reemplaza o quita quien tenga la casilla
| "plantillas.gestionar" (de inicio, Dirección y Coordinación) y el administrador.
| Las descarga cualquier persona con sesión.
*/

const TIPO_DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Storage::fake(Documento::DISCO);

    $this->coordinador = coordinadorDe('Ingeniería en Informática');
});

function word(string $nombre = 'Ficha de inscripción 2026.docx', int $kb = 80): UploadedFile
{
    return UploadedFile::fake()->create($nombre, $kb, TIPO_DOCX);
}

function tipoDocumento(string $codigo = 'ficha_inscripcion'): TipoDocumento
{
    return TipoDocumento::where('codigo', $codigo)->firstOrFail();
}

function subirPlantilla(Usuario $quien, ?UploadedFile $archivo, string $codigo = 'ficha_inscripcion'): TestResponse
{
    return test()->actingAs($quien)
        ->from(route('staff.templates.index'))
        ->put(route('staff.templates.update', tipoDocumento($codigo)), array_filter(['plantilla' => $archivo]));
}

test('la casilla viene marcada de inicio para Dirección y Coordinación, y no para el estudiante', function () {
    $this->get(route('staff.templates.index'))->assertRedirect(route('login'));

    $roles = Permiso::where('nombre', Permiso::PLANTILLAS_GESTIONAR)->firstOrFail()->roles()->pluck('nombre')->all();

    expect($roles)->toEqualCanonicalizing([Rol::DIRECTOR, Rol::COORDINADOR]);

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))->assertOk();
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get(route('staff.templates.index'))->assertOk();
    $this->actingAs(usuarioConRol(Rol::ADMINISTRADOR))->get(route('staff.templates.index'))->assertOk();

    $estudiante = crearEstudiante()->usuario;
    $this->actingAs($estudiante)->get(route('staff.templates.index'))->assertForbidden();
    subirPlantilla($estudiante, word())->assertForbidden();
    $this->actingAs($estudiante)->delete(route('staff.templates.destroy', tipoDocumento()))->assertForbidden();
});

test('sin la casilla, la coordinación ya no entra ni ve el menú', function () {
    Rol::where('nombre', Rol::COORDINADOR)->firstOrFail()->permisos()
        ->detach(Permiso::where('nombre', Permiso::PLANTILLAS_GESTIONAR)->value('id'));

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))->assertForbidden();
    subirPlantilla($this->coordinador, word())->assertForbidden();

    $this->actingAs($this->coordinador)->get(route('staff.dashboard'))
        ->assertDontSee(route('staff.templates.index'));
});

test('el menú y el panel llevan a las plantillas', function () {
    $this->actingAs($this->coordinador)->get(route('staff.dashboard'))
        ->assertSee(route('staff.templates.index'), false)
        ->assertSee('› Plantillas', false);
});

test('muestra solo la ficha y el RTM; los demás documentos se eligen en «Agregar otra plantilla»', function () {
    $html = $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertOk()
        ->assertSeeInOrder(['Ficha de inscripción', 'Lo piden:', 'Clínica', 'Registro de Trabajo Mensual', 'Agregar otra plantilla'])
        ->assertSee('Sin plantilla.')
        ->assertDontSee('Quitar plantilla')
        ->getContent();

    expect(substr_count($html, 'class="sgp-detail-panel sgp-plantilla" id="plantilla-'))->toBe(3)
        ->and($html)->toContain('id="plantilla-ficha_inscripcion"')
        ->and($html)->toContain('id="plantilla-rtm_inicial"')
        ->and($html)->not->toContain('id="plantilla-cert_antiguedad"');

    // Los certificados y demás documentos del formulario, solo como opción para agregar.
    foreach (['cert_antiguedad', 'cert_cotizaciones', 'inicio_actividades_sii', 'doc_tributario_ventas', 'contrato_servicios'] as $codigo) {
        expect($html)->toContain('<option value="'.$codigo.'"');
    }

    expect($html)->not->toContain('<option value="ficha_inscripcion"')
        ->and($html)->toContain('<option value="nuevo"');
});

test('subir una plantilla la guarda en el disco privado y deja el cambio en la bitácora', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(10, 30));

    subirPlantilla($this->coordinador, word())
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.templates.index').'#plantilla-ficha_inscripcion')
        ->assertSessionHas('plantillas_resultado', [
            'codigo' => 'ficha_inscripcion',
            'mensaje' => 'Plantilla subida. Los estudiantes ya descargan «Ficha de inscripción 2026.docx».',
        ]);

    $tipo = tipoDocumento();

    expect($tipo->plantilla_nombre)->toBe('Ficha de inscripción 2026.docx')
        ->and($tipo->plantilla_ruta)->toStartWith(TipoDocumento::PLANTILLA_CARPETA.'/')->toEndWith('.docx')
        ->and($tipo->plantilla_actualizada_por)->toBe($this->coordinador->id)
        ->and($tipo->plantilla_actualizada_en->format('Y-m-d H:i'))->toBe('2026-12-08 10:30')
        ->and(BitacoraAuditoria::where('accion', 'subir_plantilla')->sole())
        ->usuario_id->toBe($this->coordinador->id)
        ->registro_id->toBe($tipo->id)
        ->detalle->toBe(['tipo_documento' => 'ficha_inscripcion', 'antes' => null, 'despues' => 'Ficha de inscripción 2026.docx']);

    Storage::disk(Documento::DISCO)->assertExists($tipo->plantilla_ruta);

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertSee('Plantilla subida.')
        ->assertSee('Ficha de inscripción 2026.docx ↓')
        ->assertSee('Subida el 08/12/2026 a las 10:30 por '.$this->coordinador->nombre_completo)
        ->assertSee('Quitar plantilla');
});

test('reemplazar una plantilla borra el archivo anterior', function () {
    subirPlantilla($this->coordinador, word('ficha vieja.docx'));
    $anterior = tipoDocumento()->plantilla_ruta;

    $admin = usuarioConRol(Rol::ADMINISTRADOR);

    subirPlantilla($admin, UploadedFile::fake()->create('Ficha nueva.pdf', 50, 'application/pdf'))
        ->assertSessionHas('plantillas_resultado.mensaje', 'Plantilla reemplazada. Los estudiantes ya descargan «Ficha nueva.pdf».');

    $tipo = tipoDocumento();

    expect($tipo->plantilla_nombre)->toBe('Ficha nueva.pdf')
        ->and($tipo->plantilla_actualizada_por)->toBe($admin->id)
        ->and(BitacoraAuditoria::where('accion', 'subir_plantilla')->latest('id')->first()->detalle)
        ->toBe(['tipo_documento' => 'ficha_inscripcion', 'antes' => 'ficha vieja.docx', 'despues' => 'Ficha nueva.pdf']);

    Storage::disk(Documento::DISCO)->assertMissing($anterior);
    Storage::disk(Documento::DISCO)->assertExists($tipo->plantilla_ruta);
});

test('solo acepta Word, Excel o PDF de hasta 10 MB', function (UploadedFile $archivo, string $mensaje) {
    // Con el error, vuelve al recuadro del documento (no al inicio de la página).
    subirPlantilla($this->coordinador, $archivo)
        ->assertRedirect(route('staff.templates.index').'#plantilla-ficha_inscripcion')
        ->assertSessionHasErrorsIn('plantilla_ficha_inscripcion', ['plantilla' => $mensaje]);

    expect(tipoDocumento()->plantilla_ruta)->toBeNull();
    expect(Storage::disk(Documento::DISCO)->allFiles())->toBe([]);
})->with([
    'imagen' => [fn () => UploadedFile::fake()->create('ficha.png', 50, 'image/png'), 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.'],
    'Word antiguo' => [fn () => UploadedFile::fake()->create('ficha.doc', 50, 'application/msword'), 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.'],
    'PDF con nombre de Word' => [fn () => UploadedFile::fake()->create('ficha.docx', 50, 'application/pdf'), 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.'],
    'más de 10 MB' => [fn () => word('ficha.docx', 10241), 'La plantilla no puede pesar más de 10 MB.'],
]);

test('sin archivo, avisa en el panel del documento', function () {
    subirPlantilla($this->coordinador, null, 'rtm_inicial')
        ->assertSessionHasErrorsIn('plantilla_rtm_inicial', ['plantilla' => 'Elige el archivo de la plantilla.']);
});

test('el nombre de descarga no lleva caracteres que Windows no acepta', function () {
    subirPlantilla($this->coordinador, word('RTM: versión "final" 2026?.docx'), 'rtm_inicial');

    expect(tipoDocumento('rtm_inicial')->plantilla_nombre)->toBe('RTM versión final 2026.docx');
});

test('quitar una plantilla borra el archivo y deja el cambio en la bitácora', function () {
    subirPlantilla($this->coordinador, word());
    $ruta = tipoDocumento()->plantilla_ruta;

    $this->actingAs($this->coordinador)
        ->delete(route('staff.templates.destroy', tipoDocumento()))
        ->assertRedirect(route('staff.templates.index').'#plantilla-ficha_inscripcion')
        ->assertSessionHas('plantillas_resultado.mensaje', 'Plantilla quitada. Los estudiantes ya no ven el enlace para descargarla.');

    $tipo = tipoDocumento();

    expect($tipo->plantilla_ruta)->toBeNull()
        ->and($tipo->plantilla_nombre)->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'quitar_plantilla')->sole()->detalle)
        ->toBe(['tipo_documento' => 'ficha_inscripcion', 'antes' => 'Ficha de inscripción 2026.docx']);

    Storage::disk(Documento::DISCO)->assertMissing($ruta);

    // Quitarla de nuevo no hace nada.
    $this->actingAs($this->coordinador)
        ->delete(route('staff.templates.destroy', tipoDocumento()))
        ->assertSessionHas('plantillas_resultado.mensaje', '«Ficha de inscripción» ya no tenía plantilla.');

    expect(BitacoraAuditoria::where('accion', 'quitar_plantilla')->count())->toBe(1);

    // La ficha conserva su recuadro aunque no tenga plantilla.
    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertSee('id="plantilla-ficha_inscripcion"', false);
});

/** Envía «Agregar otra plantilla» como lo hace la pantalla. */
function agregarPlantilla(Usuario $quien, string $documento, ?UploadedFile $archivo, string $nombre = '', array $extra = []): TestResponse
{
    return test()->actingAs($quien)
        ->from(route('staff.templates.index'))
        ->post(route('staff.templates.store'), array_filter(['documento' => $documento, 'nombre' => $nombre, 'plantilla' => $archivo]) + $extra);
}

/** Códigos de las modalidades que piden el documento, en orden. */
function pedidoEn(string $codigo): array
{
    return tipoDocumento($codigo)->modalidades()->orderBy('modalidades.id')->pluck('codigo')->all();
}

test('el botón «Quitar plantilla» abre su ventana (va dentro de un componente de Alpine)', function () {
    subirPlantilla($this->coordinador, word());

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertSee('<button type="button" class="sgp-enlace-peligro" x-data', false)
        ->assertSee("\$dispatch('open-modal', 'quitar-plantilla-ficha_inscripcion')", false)
        ->assertSee('<form method="POST" action="'.route('staff.templates.destroy', tipoDocumento()).'"', false);
});

test('los documentos del formulario oficial son los que siembra TipoDocumentoSeeder', function () {
    expect(TipoDocumento::subibles()->pluck('codigo')->all())
        ->toEqualCanonicalizing(TipoDocumento::DEL_FORMULARIO_OFICIAL);
});

test('agregar una plantilla a otro documento del formulario le da su recuadro y su enlace en la inscripción', function () {
    // Las modalidades de un documento del formulario oficial no cambian, aunque se envíen.
    agregarPlantilla($this->coordinador, 'cert_antiguedad', word('Modelo certificado de antigüedad.docx'), extra: ['modalidades' => [Modalidad::CONVENCIONAL]])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.templates.index').'#plantilla-cert_antiguedad')
        ->assertSessionHas('plantillas_resultado', [
            'codigo' => 'cert_antiguedad',
            'mensaje' => 'Plantilla agregada. Los estudiantes ya descargan «Modelo certificado de antigüedad.docx», junto al documento en el formulario de inscripción y en su panel.',
        ]);

    expect(tipoDocumento('cert_antiguedad')->plantilla_nombre)->toBe('Modelo certificado de antigüedad.docx')
        ->and(TipoDocumento::subibles()->count())->toBe(7)
        ->and(pedidoEn('cert_antiguedad'))->toBe([Modalidad::EXPERIENCIA])
        ->and(BitacoraAuditoria::where('accion', 'pedir_documento')->exists())->toBeFalse();

    $html = $this->actingAs($this->coordinador)->get(route('staff.templates.index'))->getContent();

    expect($html)->toContain('id="plantilla-cert_antiguedad"')
        ->and($html)->not->toContain('<option value="cert_antiguedad"');

    enInscripcionAbierta();

    $this->actingAs(crearEstudiante()->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::EXPERIENCIA]))
        ->assertSeeInOrder(['Certificado de antigüedad laboral', route('templates.download', tipoDocumento('cert_antiguedad')), 'name="documentos[cert_antiguedad]"'], false);

    // Al quitarla, el recuadro sale de la lista y el documento vuelve a las opciones para agregar.
    $this->actingAs($this->coordinador)
        ->delete(route('staff.templates.destroy', tipoDocumento('cert_antiguedad')))
        ->assertRedirect(route('staff.templates.index').'#plantilla-agregar')
        ->assertSessionHas('plantillas_resultado.codigo', 'agregar');

    $html = $this->actingAs($this->coordinador)->get(route('staff.templates.index'))->getContent();

    expect($html)->not->toContain('id="plantilla-cert_antiguedad"')
        ->and($html)->toContain('<option value="cert_antiguedad"')
        // Quitar la plantilla no quita el documento de la inscripción.
        ->and(pedidoEn('cert_antiguedad'))->toBe([Modalidad::EXPERIENCIA]);
});

test('un documento nuevo se pide en las modalidades que se marquen, al final de sus documentos', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(11, 0));

    agregarPlantilla($this->coordinador, 'nuevo', word('Pauta evaluación 2026.docx'), 'Pauta de evaluación del supervisor', [
        'modalidades' => [Modalidad::CONVENCIONAL, Modalidad::CLINICA],
        'obligatorio' => '1',
        'instrucciones' => '  Pide a tu supervisor que la   complete y la firme. ',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.templates.index').'#plantilla-pauta_de_evaluacion_del_supervisor')
        ->assertSessionHas('plantillas_resultado.mensaje', 'Plantilla agregada. Los estudiantes ya descargan «Pauta evaluación 2026.docx». '
            .'«Pauta de evaluación del supervisor» ya se pide en la inscripción de Clínica Tecnológica (Taller de Integración) '
            .'y Taller de Integración + Práctica Convencional, con el enlace para descargarla.');

    $tipo = tipoDocumento('pauta_de_evaluacion_del_supervisor');

    expect(pedidoEn('pauta_de_evaluacion_del_supervisor'))->toBe([Modalidad::CLINICA, Modalidad::CONVENCIONAL])
        ->and($tipo->modalidades->pluck('pivot.orden')->all())->toBe([2, 2])
        ->and($tipo->modalidades->pluck('pivot.obligatorio')->map(fn ($valor) => (bool) $valor)->all())->toBe([true, true])
        ->and($tipo->modalidades->first()->pivot->instrucciones)->toBe('Pide a tu supervisor que la complete y la firme.')
        ->and($tipo->modalidades->first()->pivot->grupo_alternativo)->toBeNull()
        ->and(BitacoraAuditoria::where('accion', 'pedir_documento')->sole()->detalle)
        ->toBe(['tipo_documento' => 'pauta_de_evaluacion_del_supervisor', 'modalidades' => [Modalidad::CLINICA, Modalidad::CONVENCIONAL], 'obligatorio' => true]);

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertSeeInOrder(['Pauta de evaluación del supervisor', 'Lo piden: Clínica Tecnológica', 'Es obligatorio subirlo completado con la solicitud.'])
        ->assertSee('dejará de pedirse en la inscripción de');

    // En el formulario de la modalidad: con sus indicaciones, el enlace y el campo obligatorio, después de la ficha.
    enInscripcionAbierta();
    $estudiante = crearEstudiante()->usuario;

    $this->actingAs($estudiante)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertSeeInOrder([
            'name="documentos[ficha_inscripcion]"',
            'Pauta de evaluación del supervisor',
            'Pide a tu supervisor que la complete y la firme.',
            route('templates.download', $tipo),
            'name="documentos[pauta_de_evaluacion_del_supervisor]"',
            'required',
        ], false);

    $this->actingAs($estudiante)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::EXPERIENCIA]))
        ->assertDontSee('Pauta de evaluación del supervisor');

    // Sin el documento, la solicitud no se envía.
    $this->actingAs($estudiante)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasErrors('documentos.pauta_de_evaluacion_del_supervisor');

    // Al quitar la plantilla, deja de pedirse en la inscripción.
    $this->actingAs($this->coordinador)
        ->delete(route('staff.templates.destroy', $tipo))
        ->assertRedirect(route('staff.templates.index').'#plantilla-agregar')
        ->assertSessionHas('plantillas_resultado.mensaje', 'Plantilla de «Pauta de evaluación del supervisor» quitada: los estudiantes ya no la ven, '
            .'ya no se pide en la inscripción y su recuadro salió de la lista. Puedes volver a agregarla aquí.');

    expect(pedidoEn('pauta_de_evaluacion_del_supervisor'))->toBe([])
        ->and(BitacoraAuditoria::where('accion', 'quitar_plantilla')->sole()->detalle)
        ->toBe(['tipo_documento' => 'pauta_de_evaluacion_del_supervisor', 'antes' => 'Pauta evaluación 2026.docx', 'deja_de_pedirse_en' => [Modalidad::CLINICA, Modalidad::CONVENCIONAL]]);

    $this->actingAs($estudiante)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertDontSee('Pauta de evaluación del supervisor');

    // Al volver a agregarlo (desde «Agregados antes»), se eligen de nuevo sus modalidades.
    agregarPlantilla($this->coordinador, 'pauta_de_evaluacion_del_supervisor', word('Pauta v2.docx'), extra: [
        'modalidades' => [Modalidad::EMPRENDIMIENTO],
        'obligatorio' => '0',
    ])->assertSessionHasNoErrors();

    expect(pedidoEn('pauta_de_evaluacion_del_supervisor'))->toBe([Modalidad::EMPRENDIMIENTO])
        ->and((bool) tipoDocumento('pauta_de_evaluacion_del_supervisor')->modalidades->first()->pivot->obligatorio)->toBeFalse()
        ->and(tipoDocumento('pauta_de_evaluacion_del_supervisor')->modalidades->first()->pivot->orden)->toBe(5);
});

test('un documento nuevo opcional aparece como opcional y la solicitud se envía sin él', function () {
    agregarPlantilla($this->coordinador, 'nuevo', word('Reglamento.docx'), 'Reglamento de práctica firmado', [
        'modalidades' => [Modalidad::CLINICA],
        'obligatorio' => '0',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertSee('Subirlo con la solicitud es opcional.');

    enInscripcionAbierta();
    $estudiante = crearEstudiante()->usuario;

    $html = $this->actingAs($estudiante)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CLINICA]))
        ->assertSeeInOrder(['Reglamento de práctica firmado', '(opcional)'], false)
        ->getContent();

    expect($html)->toMatch('/name="documentos\[reglamento_de_practica_firmado\]"\s+accept="[^"]+"\s+x-on:change/');

    $this->actingAs($estudiante)
        ->post(route('student.practices.store', Modalidad::CLINICA), datosSolicitud(Modalidad::CLINICA))
        ->assertSessionHasNoErrors();
});

test('las modalidades marcadas deben existir', function () {
    agregarPlantilla($this->coordinador, 'nuevo', word(), 'Pauta', ['modalidades' => ['no_existe']])
        ->assertRedirect(route('staff.templates.index').'#plantilla-agregar')
        ->assertSessionHasErrorsIn('plantilla_agregar', ['modalidades.0' => 'Una de las modalidades marcadas ya no está disponible. Recarga la página.']);

    expect(TipoDocumento::subibles()->count())->toBe(7);
});

test('un documento nuevo no puede llamarse como uno del formulario oficial', function () {
    agregarPlantilla($this->coordinador, 'nuevo', word(), 'certificado de antigüedad laboral', ['modalidades' => [Modalidad::CONVENCIONAL]])
        ->assertSessionHasErrorsIn('plantilla_agregar', ['nombre' => '«Certificado de antigüedad laboral» ya se pide en la inscripción: elígelo en «¿Para qué documento?».']);

    expect(pedidoEn('cert_antiguedad'))->toBe([Modalidad::EXPERIENCIA])
        ->and(tipoDocumento('cert_antiguedad')->plantilla_ruta)->toBeNull();
});

test('agregar una plantilla de un documento nuevo crea el documento, que solo se descarga desde el panel', function () {
    agregarPlantilla($this->coordinador, 'nuevo', word('Pauta evaluación 2026.docx'), '  Pauta de evaluación   del supervisor ')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.templates.index').'#plantilla-pauta_de_evaluacion_del_supervisor')
        ->assertSessionHas('plantillas_resultado.mensaje', 'Plantilla agregada. Los estudiantes ya descargan «Pauta evaluación 2026.docx» desde su panel, en «Plantillas y formatos».');

    $tipo = tipoDocumento('pauta_de_evaluacion_del_supervisor');

    expect($tipo->nombre)->toBe('Pauta de evaluación del supervisor')
        ->and($tipo->generado_por_sistema)->toBeFalse()
        ->and($tipo->modalidades()->exists())->toBeFalse()
        ->and(BitacoraAuditoria::where('accion', 'crear_tipo_documento')->sole()->detalle)
        ->toBe(['codigo' => 'pauta_de_evaluacion_del_supervisor', 'nombre' => 'Pauta de evaluación del supervisor']);

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))
        ->assertSeeInOrder(['Pauta de evaluación del supervisor', 'No se pide en la inscripción'], false);

    $this->actingAs(crearEstudiante()->usuario)->get(route('student.dashboard'))
        ->assertSee('Pauta de evaluación del supervisor (Word) ↓');

    // Otro con el mismo nombre (sin importar mayúsculas) no se repite: ya tiene su recuadro.
    agregarPlantilla($this->coordinador, 'nuevo', word(), 'PAUTA DE EVALUACIÓN DEL SUPERVISOR')
        ->assertRedirect(route('staff.templates.index').'#plantilla-agregar')
        ->assertSessionHasErrorsIn('plantilla_agregar', ['nombre' => '«Pauta de evaluación del supervisor» ya tiene su recuadro en esta página: reemplaza ahí su plantilla.']);

    // Si se quita y se vuelve a agregar, se reutiliza el mismo documento.
    $this->actingAs($this->coordinador)->delete(route('staff.templates.destroy', $tipo));
    agregarPlantilla($this->coordinador, 'nuevo', word('Pauta v2.docx'), 'Pauta de evaluación del supervisor')->assertSessionHasNoErrors();

    expect(TipoDocumento::where('nombre', 'Pauta de evaluación del supervisor')->count())->toBe(1)
        ->and(tipoDocumento('pauta_de_evaluacion_del_supervisor')->plantilla_nombre)->toBe('Pauta v2.docx');
});

test('«Agregar otra plantilla» exige documento, nombre si es nuevo y archivo válido', function (string $documento, string $nombre, ?UploadedFile $archivo, array $errores) {
    agregarPlantilla($this->coordinador, $documento, $archivo, $nombre)
        ->assertRedirect(route('staff.templates.index').'#plantilla-agregar')
        ->assertSessionHasErrorsIn('plantilla_agregar', $errores);

    expect(TipoDocumento::subibles()->count())->toBe(7)
        ->and(TipoDocumento::whereNotNull('plantilla_ruta')->count())->toBe(0);
})->with([
    'sin documento' => ['', '', fn () => word(), ['documento' => 'Elige para qué documento es la plantilla.']],
    'documento con recuadro propio' => ['ficha_inscripcion', '', fn () => word(), ['documento' => 'Ese documento ya tiene su recuadro en esta página. Recarga la página y revísalo.']],
    'documento inexistente' => ['no_existe', '', fn () => word(), ['documento']],
    'nuevo sin nombre' => ['nuevo', '   ', fn () => word(), ['nombre' => 'Escribe el nombre del documento.']],
    'sin archivo' => ['cert_antiguedad', '', null, ['plantilla' => 'Elige el archivo de la plantilla.']],
    'imagen' => ['nuevo', 'Pauta', fn () => UploadedFile::fake()->create('pauta.png', 30, 'image/png'), ['plantilla' => 'La plantilla debe ser un archivo Word (.docx), Excel (.xlsx) o PDF.']],
]);

test('no se puede agregar un documento nuevo con el nombre de uno que genera la plataforma', function () {
    // La carta de presentación la crea TipoDocumentoSeeder.
    expect(TipoDocumento::cartaPresentacion()->generado_por_sistema)->toBeTrue();

    agregarPlantilla($this->coordinador, 'nuevo', word(), 'carta de presentación')
        ->assertSessionHasErrorsIn('plantilla_agregar', ['nombre' => 'Ese nombre es de un documento que genera la plataforma. Usa otro.']);

    expect(TipoDocumento::subibles()->count())->toBe(7);
});

test('sin la casilla no se puede agregar una plantilla', function () {
    agregarPlantilla(crearEstudiante()->usuario, 'nuevo', word(), 'Pauta')->assertForbidden();

    expect(TipoDocumento::subibles()->count())->toBe(7);
});

test('los documentos que genera el sistema no tienen plantilla', function () {
    $carta = TipoDocumento::cartaPresentacion();

    $this->actingAs($this->coordinador)->get(route('staff.templates.index'))->assertDontSee('Carta de presentación');
    subirPlantilla($this->coordinador, word(), 'carta_presentacion')->assertNotFound();
    $this->actingAs($this->coordinador)->get(route('templates.download', $carta))->assertNotFound();
});

test('el estudiante descarga la plantilla con su nombre, desde el formulario y su panel', function () {
    subirPlantilla($this->coordinador, word());
    enInscripcionAbierta();

    $estudiante = crearEstudiante()->usuario;
    $enlace = route('templates.download', tipoDocumento());

    expect($enlace)->toEndWith('/plantillas/ficha_inscripcion/descargar');

    $this->actingAs($estudiante)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertOk()
        ->assertSeeInOrder(['Ficha de inscripción', $enlace, 'Descargar plantilla (Word) ↓', 'name="documentos[ficha_inscripcion]"'], false);

    $this->actingAs($estudiante)->get(route('student.dashboard'))
        ->assertSee('› Plantillas y formatos', false)
        ->assertSee($enlace, false)
        ->assertSee('Ficha de inscripción (Word) ↓');

    $descarga = $this->actingAs($estudiante)->get($enlace);

    // El nombre con tilde va en filename* (UTF-8); filename lleva la versión sin tildes.
    $descarga->assertOk()
        ->assertHeader('Content-Type', TIPO_DOCX)
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('Ficha de inscripcion 2026.docx');

    expect($descarga->headers->get('Content-Disposition'))
        ->toContain("filename*=utf-8''Ficha%20de%20inscripci%C3%B3n%202026.docx");
});

test('sin plantilla, el estudiante no ve enlaces ni la tarjeta, y la descarga da 404', function () {
    enInscripcionAbierta();
    $estudiante = crearEstudiante()->usuario;

    $this->actingAs($estudiante)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::EXPERIENCIA]))
        ->assertOk()
        ->assertDontSee('Descargar plantilla');

    $this->actingAs($estudiante)->get(route('student.dashboard'))->assertDontSee('Plantillas y formatos');
    $this->actingAs($estudiante)->get(route('templates.download', tipoDocumento()))->assertNotFound();

});

test('sin sesión, la descarga lleva al inicio de sesión', function () {
    subirPlantilla($this->coordinador, word());
    auth()->forgetGuards();

    $this->get(route('templates.download', tipoDocumento()))->assertRedirect(route('login'));
});

test('al responder una corrección, el estudiante también ve la plantilla', function () {
    subirPlantilla($this->coordinador, word('RTM 2026.docx'), 'rtm_inicial');

    $estudiante = crearEstudiante();
    $solicitud = crearSolicitud($estudiante, Modalidad::EXPERIENCIA, Estado::REQUIERE_CORRECCION);

    $this->actingAs($estudiante->usuario)
        ->get(route('student.practices.show', $solicitud))
        ->assertOk()
        ->assertSeeInOrder(['name="documentos[cert_cotizaciones]"', route('templates.download', tipoDocumento('rtm_inicial')), 'name="documentos[rtm_inicial]"'], false);
});

test('volver a sembrar los documentos conserva los que se agregaron desde «Plantillas»', function () {
    agregarPlantilla($this->coordinador, 'nuevo', word(), 'Pauta del supervisor', ['modalidades' => [Modalidad::CONVENCIONAL]])
        ->assertSessionHasNoErrors();
    $pauta = TipoDocumento::where('nombre', 'Pauta del supervisor')->sole();
    $orden = DB::table('modalidad_tipo_documento')->where('tipo_documento_id', $pauta->id)->value('orden');

    $this->seed(TipoDocumentoSeeder::class);

    expect(pedidoEn($pauta->codigo))->toBe([Modalidad::CONVENCIONAL])
        ->and(DB::table('modalidad_tipo_documento')->where('tipo_documento_id', $pauta->id)->value('orden'))->toBe($orden)
        ->and(pedidoEn('ficha_inscripcion'))->toBe([Modalidad::CLINICA, Modalidad::CONVENCIONAL, Modalidad::EXPERIENCIA, Modalidad::EMPRENDIMIENTO])
        ->and(pedidoEn('rtm_inicial'))->toBe([Modalidad::EXPERIENCIA, Modalidad::EMPRENDIMIENTO]);
});
