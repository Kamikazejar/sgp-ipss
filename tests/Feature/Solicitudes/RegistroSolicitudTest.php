<?php

use App\Actions\RegistrarSolicitud;
use App\Models\BitacoraAuditoria;
use App\Models\CentroPractica;
use App\Models\Documento;
use App\Models\Estado;
use App\Models\Modalidad;
use App\Models\Solicitud;
use App\Models\Supervisor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    enInscripcionAbierta();
    Storage::fake(Documento::DISCO);

    $this->estudiante = crearEstudiante();
    $this->usuario = $this->estudiante->usuario;
});

function enviarSolicitud(string $modalidad, array $datos)
{
    return test()->actingAs(test()->usuario)->post(route('student.practices.store', $modalidad), $datos);
}

test('una práctica convencional crea la solicitud completa', function () {
    $respuesta = enviarSolicitud(Modalidad::CONVENCIONAL, datosSolicitud(Modalidad::CONVENCIONAL));

    $solicitud = Solicitud::firstOrFail();

    $respuesta->assertSessionHasNoErrors()
        ->assertRedirect(route('student.practices.show', $solicitud))
        ->assertSessionHas('practice_success');

    expect($solicitud)
        ->folio->toBe('2026-T3-'.str_pad((string) $solicitud->id, 5, '0', STR_PAD_LEFT))
        ->estudiante_id->toBe($this->estudiante->id)
        ->periodo_id->toBe(periodoT3()->id)
        ->horas_comprometidas->toBe(360)
        ->cargo->toBe('Desarrollador de software')
        ->titulo_intermedio->toBeFalse();

    expect($solicitud->centroPractica)
        ->rut_empresa->toBe('76123456-0')
        ->razon_social->toBe('Empresa Tecnológica SpA');

    expect($solicitud->supervisor)
        ->rut->toBe('11111111-1')
        ->nombre->toBe('Supervisora de Prueba')
        ->telefono->toBe('+56 9 0000 0001')
        ->email->toBe('supervisora@empresa.cl')
        ->centro_practica_id->toBe($solicitud->centro_practica_id);

    // Primer registro del historial: recepcionado, hecho por el estudiante.
    expect($solicitud->historial)->toHaveCount(1)
        ->and($solicitud->estado_actual->codigo)->toBe(Estado::RECEPCIONADO)
        ->and($solicitud->historial->first()->usuario_id)->toBe($this->usuario->id);

    $documento = $solicitud->documentos()->with('tipoDocumento')->sole();

    expect($documento)
        ->nombre_original->toBe('ficha.pdf')
        ->subido_por->toBe($this->usuario->id)
        ->estado_revision->toBe('pendiente')
        ->and($documento->tipoDocumento->codigo)->toBe('ficha_inscripcion')
        ->and(strlen($documento->hash_sha256))->toBe(64);

    Storage::disk(Documento::DISCO)->assertExists($documento->ruta_almacenamiento);
});

/** Otro estudiante inscribe la convencional con la empresa y el supervisor ya registrados. */
function inscribirConEmpresaRegistrada(array $cambios = []): Solicitud
{
    $otro = crearEstudiante();

    test()->actingAs($otro->usuario)
        ->post(route('student.practices.store', Modalidad::CONVENCIONAL), [
            ...datosSolicitud(Modalidad::CONVENCIONAL),
            ...$cambios,
        ])
        ->assertSessionHasNoErrors();

    return Solicitud::where('estudiante_id', $otro->id)->sole();
}

test('al registrar una empresa y un supervisor nuevos no se escribe en la bitácora', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, datosSolicitud(Modalidad::CONVENCIONAL))->assertSessionHasNoErrors();

    expect(BitacoraAuditoria::count())->toBe(0);
});

test('una empresa y un supervisor ya registrados se reutilizan por RUT; sin cambios no hay bitácora', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, datosSolicitud(Modalidad::CONVENCIONAL))->assertSessionHasNoErrors();

    $segunda = inscribirConEmpresaRegistrada();

    expect(CentroPractica::count())->toBe(1)
        ->and(Supervisor::count())->toBe(1)
        ->and($segunda->centro_practica_id)->toBe(CentroPractica::first()->id)
        ->and(BitacoraAuditoria::count())->toBe(0);
});

test('lo que corrige el estudiante actualiza la empresa y el supervisor, y queda en la bitácora', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, datosSolicitud(Modalidad::CONVENCIONAL))->assertSessionHasNoErrors();

    $segunda = inscribirConEmpresaRegistrada([
        'empresa_razon_social' => 'Empresa Tecnológica Limitada',
        'supervisor_email' => 'nuevo.correo@empresa.cl',
        'supervisor_telefono' => '+56 9 1234 5678',
    ]);

    $centro = CentroPractica::sole();
    $supervisor = Supervisor::sole();

    expect($centro->razon_social)->toBe('Empresa Tecnológica Limitada')
        ->and($supervisor->email)->toBe('nuevo.correo@empresa.cl')
        ->and($supervisor->rut)->toBe('11111111-1');

    expect(BitacoraAuditoria::where('accion', 'actualizar_centro_practica')->sole())
        ->usuario_id->toBe($segunda->estudiante->usuario_id)
        ->entidad->toBe('centros_practica')
        ->registro_id->toBe($centro->id)
        ->detalle->toEqual([
            'antes' => ['razon_social' => 'Empresa Tecnológica SpA'],
            'despues' => ['razon_social' => 'Empresa Tecnológica Limitada'],
            'solicitud_id' => $segunda->id,
            'folio' => $segunda->folio,
        ]);

    expect(BitacoraAuditoria::where('accion', 'actualizar_supervisor')->sole())
        ->entidad->toBe('supervisores')
        ->registro_id->toBe($supervisor->id)
        ->detalle->toMatchArray([
            'antes' => ['email' => 'supervisora@empresa.cl', 'telefono' => '+56 9 0000 0001'],
            'despues' => ['email' => 'nuevo.correo@empresa.cl', 'telefono' => '+56 9 1234 5678'],
        ]);
});

test('usar una empresa o un supervisor inactivo los reactiva y queda en la bitácora', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, datosSolicitud(Modalidad::CONVENCIONAL))->assertSessionHasNoErrors();
    CentroPractica::query()->update(['activo' => false]);
    Supervisor::query()->update(['activo' => false]);

    inscribirConEmpresaRegistrada();

    expect(Solicitud::count())->toBe(2)
        ->and(CentroPractica::sole()->activo)->toBeTrue()
        ->and(Supervisor::sole()->activo)->toBeTrue();

    foreach (['actualizar_centro_practica', 'actualizar_supervisor'] as $accion) {
        expect(BitacoraAuditoria::where('accion', $accion)->sole()->detalle)
            ->toMatchArray(['antes' => ['activo' => false], 'despues' => ['activo' => true]]);
    }
});

test('si el supervisor se cambió de empresa, queda registrado en la nueva y el registro anterior se conserva', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, datosSolicitud(Modalidad::CONVENCIONAL))->assertSessionHasNoErrors();

    $segunda = inscribirConEmpresaRegistrada([
        'empresa_rut' => '77.777.777-7',
        'empresa_razon_social' => 'Otra Empresa SpA',
    ]);

    $primera = Solicitud::oldest('id')->first();

    expect(CentroPractica::count())->toBe(2)
        ->and(Supervisor::count())->toBe(2)
        ->and($primera->supervisor->centro_practica_id)->toBe($primera->centro_practica_id)
        ->and($segunda->supervisor->centro_practica_id)->toBe($segunda->centro_practica_id)
        ->and($segunda->supervisor_id)->not->toBe($primera->supervisor_id)
        ->and($primera->centroPractica->razon_social)->toBe('Empresa Tecnológica SpA')
        ->and(BitacoraAuditoria::count())->toBe(0);
});

test('la convencional exige empresa, supervisor y fechas', function (string $campo) {
    $datos = datosSolicitud(Modalidad::CONVENCIONAL);
    unset($datos[$campo]);

    enviarSolicitud(Modalidad::CONVENCIONAL, $datos)->assertSessionHasErrors($campo);

    expect(Solicitud::count())->toBe(0);
})->with([
    'empresa_rut', 'empresa_razon_social',
    'supervisor_rut', 'supervisor_nombre', 'supervisor_telefono', 'supervisor_email',
    'cargo', 'horario', 'descripcion_funciones', 'fecha_inicio_practica', 'fecha_termino_practica',
]);

test('de la empresa solo se guardan RUT y razón social, y del supervisor sus datos de contacto', function () {
    // Campos que ya no tiene el formulario: si llegan, se ignoran.
    enviarSolicitud(Modalidad::CONVENCIONAL, [
        ...datosSolicitud(Modalidad::CONVENCIONAL),
        'empresa_giro' => 'Desarrollo de software',
        'empresa_email' => 'contacto@empresa.cl',
        'supervisor_cargo' => 'Jefa de Informática',
    ])->assertSessionHasNoErrors();

    expect(CentroPractica::sole()->getAttributes())
        ->toHaveKeys(['rut_empresa', 'razon_social'])
        ->not->toHaveKeys(['giro', 'direccion', 'comuna_id', 'telefono', 'email']);

    expect(Supervisor::sole()->getAttributes())
        ->toHaveKeys(['rut', 'nombre', 'telefono', 'email'])
        ->not->toHaveKeys(['cargo', 'departamento', 'celular']);
});

test('la fecha de término debe ser posterior a la de inicio', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, [
        ...datosSolicitud(Modalidad::CONVENCIONAL),
        'fecha_inicio_practica' => '2026-12-01',
        'fecha_termino_practica' => '2026-11-01',
    ])->assertSessionHasErrors('fecha_termino_practica');
});

test('los RUT se validan con el dígito verificador', function () {
    enviarSolicitud(Modalidad::CONVENCIONAL, [
        ...datosSolicitud(Modalidad::CONVENCIONAL),
        'empresa_rut' => '76.123.456-1',
        'supervisor_rut' => '11.111.111-2',
    ])->assertSessionHasErrors([
        'empresa_rut' => 'El RUT de la empresa no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.',
        'supervisor_rut' => 'El RUT del supervisor no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.',
    ]);
});

test('solo se aceptan PDF de hasta 10 MB', function () {
    $datos = datosSolicitud(Modalidad::CLINICA);

    enviarSolicitud(Modalidad::CLINICA, [...$datos, 'documentos' => ['ficha_inscripcion' => pdf('ficha.docx')]])
        ->assertSessionHasErrors('documentos.ficha_inscripcion');

    enviarSolicitud(Modalidad::CLINICA, [...$datos, 'documentos' => ['ficha_inscripcion' => pdf('ficha.pdf', 10241)]])
        ->assertSessionHasErrors('documentos.ficha_inscripcion');

    enviarSolicitud(Modalidad::CLINICA, [...$datos, 'documentos' => ['ficha_inscripcion' => pdf('ficha.pdf', 10240)]])
        ->assertSessionHasNoErrors();
});

test('si el servidor corta la subida, el mensaje indica el formato y el tamaño máximo', function () {
    // UPLOAD_ERR_INI_SIZE: el archivo superó upload_max_filesize y PHP lo descartó.
    $cortado = new UploadedFile(__FILE__, 'ficha.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

    enviarSolicitud(Modalidad::CLINICA, [
        ...datosSolicitud(Modalidad::CLINICA),
        'documentos' => ['ficha_inscripcion' => $cortado],
    ])->assertSessionHasErrors([
        'documentos.ficha_inscripcion' => 'El documento «Ficha de inscripción» no se pudo cargar. Verifica que sea un PDF de máximo 10 MB e inténtalo de nuevo.',
    ]);

    expect(Solicitud::count())->toBe(0);
});

test('la clínica solo pide la ficha y usa las fechas del periodo', function () {
    enviarSolicitud(Modalidad::CLINICA, [
        ...datosSolicitud(Modalidad::CLINICA),
        ...datosEmpresa(), // Se ignoran: la clínica no tiene empresa.
    ])->assertSessionHasNoErrors();

    $solicitud = Solicitud::firstOrFail();

    expect($solicitud)
        ->centro_practica_id->toBeNull()
        ->supervisor_id->toBeNull()
        ->horas_comprometidas->toBeNull()
        ->cargo->toBeNull()
        ->and($solicitud->fecha_inicio_practica->toDateString())->toBe('2026-10-05')
        ->and($solicitud->fecha_termino_practica->toDateString())->toBe('2026-12-20');

    expect(CentroPractica::count())->toBe(0);
});

test('la clínica exige la ficha de inscripción', function () {
    enviarSolicitud(Modalidad::CLINICA, ['titulo_intermedio' => '0'])
        ->assertSessionHasErrors('documentos.ficha_inscripcion');
});

test('la experiencia profesional acepta antigüedad o cotizaciones', function (string $certificado) {
    $datos = datosSolicitud(Modalidad::EXPERIENCIA);
    unset($datos['documentos']['cert_antiguedad']);
    $datos['documentos'][$certificado] = pdf($certificado.'.pdf');

    enviarSolicitud(Modalidad::EXPERIENCIA, $datos)->assertSessionHasNoErrors();

    expect(Solicitud::firstOrFail()->documentos)->toHaveCount(3);
})->with(['cert_antiguedad', 'cert_cotizaciones']);

test('la experiencia profesional exige al menos un certificado y el RTM', function () {
    $datos = datosSolicitud(Modalidad::EXPERIENCIA);
    unset($datos['documentos']['cert_antiguedad'], $datos['documentos']['rtm_inicial']);

    enviarSolicitud(Modalidad::EXPERIENCIA, $datos)
        ->assertSessionHasErrors(['documentos.cert_antiguedad', 'documentos.cert_cotizaciones', 'documentos.rtm_inicial']);
});

test('con contrato indefinido las fechas de la práctica siguen siendo obligatorias', function () {
    $datos = [...datosSolicitud(Modalidad::EXPERIENCIA), 'contrato_indefinido' => '1'];
    unset($datos['fecha_termino_practica']);

    enviarSolicitud(Modalidad::EXPERIENCIA, $datos)->assertSessionHasErrors('fecha_termino_practica');

    enviarSolicitud(Modalidad::EXPERIENCIA, [...datosSolicitud(Modalidad::EXPERIENCIA), 'contrato_indefinido' => '1'])
        ->assertSessionHasNoErrors();

    expect(Solicitud::firstOrFail())
        ->contrato_indefinido->toBeTrue()
        ->supervisor_id->not->toBeNull();
});

test('el emprendimiento sin empresa queda sin centro ni supervisor', function () {
    enviarSolicitud(Modalidad::EMPRENDIMIENTO, [
        ...datosSolicitud(Modalidad::EMPRENDIMIENTO),
        'empresa_rut' => '76.123.456-0', // Se ignora si no marca que tiene empresa.
    ])->assertSessionHasNoErrors();

    expect(Solicitud::firstOrFail())
        ->centro_practica_id->toBeNull()
        ->supervisor_id->toBeNull()
        ->horas_comprometidas->toBe(360);
});

test('el emprendimiento con empresa registra la empresa sin supervisor', function () {
    enviarSolicitud(Modalidad::EMPRENDIMIENTO, [
        ...datosSolicitud(Modalidad::EMPRENDIMIENTO),
        ...datosEmpresa(),
        'tiene_empresa' => '1',
    ])->assertSessionHasNoErrors();

    $solicitud = Solicitud::firstOrFail();

    expect($solicitud->centroPractica->rut_empresa)->toBe('76123456-0')
        ->and($solicitud->supervisor_id)->toBeNull()
        ->and(Supervisor::count())->toBe(0);
});

test('el emprendimiento con empresa exige sus datos', function () {
    enviarSolicitud(Modalidad::EMPRENDIMIENTO, [...datosSolicitud(Modalidad::EMPRENDIMIENTO), 'tiene_empresa' => '1'])
        ->assertSessionHasErrors(['empresa_rut', 'empresa_razon_social']);
});

test('el emprendimiento acepta boletas o contrato y exige el inicio de actividades', function () {
    $datos = datosSolicitud(Modalidad::EMPRENDIMIENTO);
    unset($datos['documentos']['doc_tributario_ventas']);
    $datos['documentos']['contrato_servicios'] = pdf('contrato.pdf');

    enviarSolicitud(Modalidad::EMPRENDIMIENTO, $datos)->assertSessionHasNoErrors();

    $sinSii = datosSolicitud(Modalidad::EMPRENDIMIENTO);
    unset($sinSii['documentos']['inicio_actividades_sii']);

    $otro = crearEstudiante();
    $this->actingAs($otro->usuario)
        ->post(route('student.practices.store', Modalidad::EMPRENDIMIENTO), $sinSii)
        ->assertSessionHasErrors('documentos.inicio_actividades_sii');
});

test('en carreras con título intermedio la respuesta es obligatoria y se guarda', function () {
    $datos = datosSolicitud(Modalidad::CLINICA);
    unset($datos['titulo_intermedio']);

    enviarSolicitud(Modalidad::CLINICA, $datos)->assertSessionHasErrors('titulo_intermedio');

    enviarSolicitud(Modalidad::CLINICA, [...datosSolicitud(Modalidad::CLINICA), 'titulo_intermedio' => '1'])
        ->assertSessionHasNoErrors();

    expect(Solicitud::firstOrFail()->titulo_intermedio)->toBeTrue();
});

test('en carreras técnicas el título intermedio siempre queda en false', function () {
    $tecnico = crearEstudiante('Técnico en Ciberseguridad');

    $this->actingAs($tecnico->usuario)
        ->post(route('student.practices.store', Modalidad::CLINICA), [
            ...datosSolicitud(Modalidad::CLINICA),
            'titulo_intermedio' => '1',
        ])
        ->assertSessionHasNoErrors();

    expect(Solicitud::firstOrFail()->titulo_intermedio)->toBeFalse();
});

test('el estudiante no puede cambiar su identidad ni el periodo desde el formulario', function () {
    $otro = crearEstudiante();

    enviarSolicitud(Modalidad::CLINICA, [
        ...datosSolicitud(Modalidad::CLINICA),
        'estudiante_id' => $otro->id,
        'periodo_id' => 999,
        'folio' => 'FALSO',
    ])->assertSessionHasNoErrors();

    expect(Solicitud::firstOrFail())
        ->estudiante_id->toBe($this->estudiante->id)
        ->periodo_id->toBe(periodoT3()->id)
        ->folio->not->toBe('FALSO');
});

test('la clínica no guarda cargo, horario ni funciones aunque lleguen', function () {
    $modalidad = Modalidad::where('codigo', Modalidad::CLINICA)->with('requisitos')->firstOrFail();

    $solicitud = app(RegistrarSolicitud::class)(
        $this->estudiante,
        $modalidad,
        periodoT3(),
        datosPractica() + ['titulo_intermedio' => false],
        ['ficha_inscripcion' => pdf()],
    );

    expect($solicitud->cargo)->toBeNull()
        ->and($solicitud->horario)->toBeNull()
        ->and($solicitud->descripcion_funciones)->toBeNull()
        ->and($solicitud->fecha_inicio_practica->toDateString())->toBe(periodoT3()->fecha_inicio->toDateString());
});
