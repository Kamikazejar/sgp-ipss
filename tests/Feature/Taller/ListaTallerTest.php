<?php

use App\Actions\InscribirDeOficio;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\Modalidad;
use App\Models\Notificacion;
use App\Models\PeriodoAcademico;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Notifications\InscripcionDeOficio;
use App\Rules\RutChileno;
use App\Support\InformeTaller;
use App\Support\ListaTaller;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

/*
| HU-05, enrolamiento universal en el Taller de Integración: Coordinación sube la lista del
| periodo y quien no tiene solicitud queda inscrito de oficio en la Clínica Tecnológica (con
| cuenta básica si no tenía). Hoy: 15-10-2026, con el T3-2026 en curso y la inscripción cerrada.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    $this->withoutMiddleware(PreventRequestForgery::class);

    $this->coordinador = coordinadorDe('Ingeniería en Informática');
    $this->informatica = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
    $this->periodo = periodoT3();
});

/** RUT válido con puntos a partir del cuerpo: «20.111.222-K». */
function rutDe(string $cuerpo): string
{
    return RutChileno::conPuntos($cuerpo.'-'.RutChileno::digitoVerificador($cuerpo));
}

/** @param  list<list<string>>  $filas */
function planillaDeLista(array $filas, string $separador = ';', ?array $encabezados = null): UploadedFile
{
    $lineas = array_map(fn (array $fila) => implode($separador, $fila), [$encabezados ?? ListaTaller::ENCABEZADOS, ...$filas]);

    return UploadedFile::fake()->createWithContent('lista-t3.csv', "\u{FEFF}".implode("\r\n", $lineas)."\r\n");
}

function subirLista(UploadedFile $planilla, ?PeriodoAcademico $periodo = null)
{
    return test()->actingAs(test()->coordinador)->post(route('staff.teams.import'), [
        'periodo' => ($periodo ?? test()->periodo)->id,
        'carrera' => test()->informatica->id,
        'lista' => $planilla,
    ]);
}

/** Un estudiante con su cuenta y su ficha completa, con correo y RUT conocidos. */
function estudianteRegistrado(string $correo, string $cuerpoRut, string $carrera = 'Ingeniería en Informática'): Estudiante
{
    $estudiante = crearEstudiante($carrera);
    $estudiante->update(['rut' => RutChileno::normalizar(rutDe($cuerpoRut))]);
    $estudiante->usuario->update(['email' => $correo]);

    return $estudiante->fresh('usuario');
}

test('coordination sees the roster page and downloads the template; students cannot', function () {
    $this->actingAs($this->coordinador)
        ->get(route('staff.teams.roster'))
        ->assertOk()
        ->assertSee('Subir la lista de Ingeniería en Informática, periodo T3-2026')
        ->assertSee('Descargar la plantilla (.csv)')
        ->assertDontSee('sigue abierta');

    $plantilla = $this->get(route('staff.teams.template'))->assertOk()->assertDownload('plantilla-lista-taller.csv');
    expect($plantilla->streamedContent())->toBe("\u{FEFF}RUT;Nombres;Apellido paterno;Apellido materno;Correo;Título\r\n");

    $this->get(route('staff.teams.index'))->assertSee('Lista del Taller (sin solicitud)');

    $this->actingAs(crearEstudiante()->usuario)->get(route('staff.teams.roster'))->assertForbidden();
});

test('a student without account gets a basic one and an approved Clínica request de oficio', function () {
    subirLista(planillaDeLista([[rutDe('20111222'), 'TOMÁS ANDRÉS', 'FUENTES', 'ROJAS', 'Tomas.Fuentes@estudiante.ipss.cl', '']]))
        ->assertRedirect(route('staff.teams.roster', ['periodo' => $this->periodo->id, 'carrera' => $this->informatica->id]))
        ->assertSessionHas('lista_resultado.filas', 1);

    $usuario = Usuario::where('email', 'tomas.fuentes@estudiante.ipss.cl')->firstOrFail();
    expect($usuario->nombre_completo)->toBe('Tomás Andrés Fuentes Rojas')
        ->and($usuario->tieneContrasenaLocal())->toBeFalse()
        ->and($usuario->tieneRol(Rol::ESTUDIANTE))->toBeTrue()
        ->and($usuario->activo)->toBeTrue();

    $ficha = $usuario->estudiante;
    expect($ficha->rut)->toBe(RutChileno::normalizar(rutDe('20111222')))
        ->and($ficha->carrera_id)->toBe($this->informatica->id)
        ->and($ficha->telefono)->toBeNull()
        ->and($ficha->perfilCompleto())->toBeFalse();

    $solicitud = $ficha->solicitudes()->with(['modalidad', 'historial.estado', 'primerHistorial.estado'])->sole();
    expect($solicitud->modalidad->codigo)->toBe(Modalidad::CLINICA)
        ->and($solicitud->periodo_id)->toBe($this->periodo->id)
        ->and($solicitud->titulo_intermedio)->toBeFalse()
        ->and($solicitud->fecha_inicio_practica->toDateString())->toBe('2026-10-05')
        ->and($solicitud->historial)->toHaveCount(1)
        ->and($solicitud->historial[0]->estado->codigo)->toBe(Estado::APROBADA)
        ->and($solicitud->historial[0]->usuario_id)->toBe($this->coordinador->id)
        ->and($solicitud->historial[0]->comentario)->toBe(Solicitud::COMENTARIO_DE_OFICIO)
        ->and($solicitud->esDeOficio())->toBeTrue()
        ->and($solicitud->nombreDeModalidad())->toBe('Clínica Tecnológica (Taller de Integración) · de oficio');

    $bitacora = BitacoraAuditoria::where('accion', 'inscribir_de_oficio')->sole();
    expect($bitacora->detalle['cuenta'])->toBe(InscribirDeOficio::CUENTA_NUEVA)
        ->and($bitacora->usuario_id)->toBe($this->coordinador->id);

    Notification::assertSentTo($usuario, InscripcionDeOficio::class, function (InscripcionDeOficio $aviso) use ($usuario) {
        $correo = implode(' ', $aviso->toMail($usuario)->introLines);

        return $aviso->enlace() === route('password.request')
            && str_contains($correo, 'te inscribió de oficio en el Taller de Integración del periodo T3-2026')
            && str_contains($correo, 'crea tu contraseña');
    });
    expect(Notificacion::where('usuario_id', $usuario->id)->where('canal', Notificacion::CANAL_PLATAFORMA)->count())->toBe(1);

    // El resultado se ve en la petición que sigue a la subida.
    $this->get(route('staff.teams.roster', ['periodo' => $this->periodo->id, 'carrera' => $this->informatica->id]))
        ->assertSee('Se inscribió de oficio a 1 (1 con cuenta nueva)')
        ->assertSee('cuenta nueva');

    // Queda sin equipo, para ubicarlo en «Equipos», marcado «de oficio».
    expect(InformeTaller::de($this->periodo, $this->informatica)->sinEquipo->pluck('id')->all())->toBe([$solicitud->id]);

    $this->get(route('staff.teams.index'))->assertSee('Tomás Andrés Fuentes Rojas')->assertSee('de oficio');
    $this->get(route('staff.teams.report'))->assertSeeInOrder(['Clínica Tecnológica: sin equipo', 'Tomás Andrés Fuentes Rojas', 'de oficio']);

    $this->get(route('staff.practices.show', $solicitud))
        ->assertOk()
        ->assertSee('Sin completar: lo completa el estudiante al entrar');
});

test('a request de oficio stands out in its detail and can be filtered in the requests list', function () {
    $normal = crearSolicitud(estudianteRegistrado('con.solicitud@estudiante.ipss.cl', '20333444'), Modalidad::CLINICA, Estado::APROBADA);
    subirLista(planillaDeLista([[rutDe('20111222'), 'TOMÁS ANDRÉS', 'FUENTES', 'ROJAS', 'tomas.fuentes@estudiante.ipss.cl', '']]));
    $deOficio = Solicitud::deOficio()->sole();

    expect($deOficio->estudiante->usuario->email)->toBe('tomas.fuentes@estudiante.ipss.cl');

    // Detalle del revisor: marca junto al número y aviso con quién la creó y cuándo.
    $this->get(route('staff.practices.show', $deOficio))
        ->assertOk()
        ->assertSee('<span class="sgp-marca-oficio">de oficio</span>', false)
        ->assertSeeInOrder(['Solicitud creada de oficio', 'No la envió el estudiante', $this->coordinador->nombre_completo, '15/10/2026 a las 10:00', 'T3-2026'])
        ->assertSee('Clínica Tecnológica (Taller de Integración) · de oficio')
        ->assertSee('Fecha de inscripción')
        ->assertSee('Inscrita de oficio: no lleva documentos.');

    $this->get(route('staff.practices.show', $normal))
        ->assertOk()
        ->assertDontSee('Solicitud creada de oficio')
        ->assertDontSee('sgp-marca-oficio', false)
        ->assertSee('Fecha de envío');

    // Lista: la opción del filtro va bajo la Clínica, y la marca en la columna «Modalidad».
    $this->get(route('staff.practices.index'))
        ->assertOk()
        ->assertSeeInOrder(['Clínica Tecnológica (Taller de Integración)', 'Clínica Tecnológica · solo las inscritas de oficio', 'Práctica Convencional'])
        ->assertSee('Solicitudes registradas (2)')
        ->assertSee('Inscrita de oficio por Coordinación desde la lista del Taller');

    $this->get(route('staff.practices.index', ['modalidad' => 'de_oficio']))
        ->assertOk()
        ->assertSee('Solicitudes registradas (1)')
        ->assertSee($deOficio->folio)
        ->assertDontSee($normal->folio)
        ->assertSee('<option value="de_oficio" selected', false);

    $this->get(route('staff.practices.index', ['modalidad' => Modalidad::CLINICA]))
        ->assertSee('Solicitudes registradas (2)');

    // El estudiante, con su perfil completo, ve el aviso en su versión.
    $deOficio->estudiante->update(['telefono' => '+56 9 1234 5678', 'direccion' => 'Calle Prueba 123', 'comuna_id' => Comuna::factory()->create()->id, 'anio_ingreso' => 2023]);

    $this->actingAs($deOficio->estudiante->usuario)
        ->get(route('student.practices.show', $deOficio))
        ->assertOk()
        ->assertSeeInOrder(['Inscripción de oficio', 'Coordinación te inscribió en la Clínica Tecnológica el 15/10/2026'])
        ->assertSee('No tienes que enviar documentos.')
        ->assertDontSee('Solicitud creada de oficio');
});

test('only students without a request in the period are enrolled, and uploading again repeats nothing', function () {
    $sinSolicitud = estudianteRegistrado('sin.solicitud@estudiante.ipss.cl', '20222333');
    $conSolicitud = estudianteRegistrado('con.solicitud@estudiante.ipss.cl', '20333444');
    crearSolicitud($conSolicitud, Modalidad::CONVENCIONAL, Estado::APROBADA);
    $rechazado = estudianteRegistrado('rechazado@estudiante.ipss.cl', '20444555');
    crearSolicitud($rechazado, Modalidad::CONVENCIONAL, Estado::RECHAZADA);

    $sinPerfil = usuarioConRol(Rol::ESTUDIANTE);
    $sinPerfil->update(['email' => 'sin.perfil@estudiante.ipss.cl']);

    $planilla = fn () => planillaDeLista([
        [rutDe('20222333'), 'Sin', 'Solicitud', '', 'sin.solicitud@estudiante.ipss.cl', ''],
        [rutDe('20333444'), 'Con', 'Solicitud', '', 'con.solicitud@estudiante.ipss.cl', ''],
        [rutDe('20444555'), 'Fue', 'Rechazado', '', 'rechazado@estudiante.ipss.cl', ''],
        [rutDe('20555666'), 'Sin', 'Perfil', '', 'sin.perfil@estudiante.ipss.cl', 'intermedio'],
    ]);

    $usuarios = Usuario::count();

    subirLista($planilla());
    $resultado = session('lista_resultado');

    expect(collect($resultado['inscritos'])->pluck('cuenta', 'rut')->all())->toBe([
        RutChileno::normalizar(rutDe('20222333')) => InscribirDeOficio::CUENTA_EXISTENTE,
        RutChileno::normalizar(rutDe('20444555')) => InscribirDeOficio::CUENTA_EXISTENTE,
        RutChileno::normalizar(rutDe('20555666')) => InscribirDeOficio::FICHA_BASICA,
    ])
        ->and($resultado['conSolicitud'])->toHaveCount(1)
        ->and($resultado['conSolicitud'][0])->toContain('ya tiene su solicitud N.º')
        ->and($resultado['omitidos'])->toBe([]);

    expect($conSolicitud->solicitudes()->count())->toBe(1)
        ->and($sinPerfil->fresh()->estudiante->rut)->toBe(RutChileno::normalizar(rutDe('20555666')))
        ->and($sinPerfil->estudiante->solicitudes()->sole()->titulo_intermedio)->toBeTrue()
        ->and(Usuario::count())->toBe($usuarios); // Todos tenían cuenta: no se creó ninguna.

    subirLista($planilla());

    expect(session('lista_resultado.inscritos'))->toBe([])
        ->and(session('lista_resultado.conSolicitud'))->toHaveCount(4)
        ->and(Solicitud::count())->toBe(5);
});

test('rows with problems are skipped and explained', function () {
    estudianteRegistrado('ana@estudiante.ipss.cl', '20666777');
    estudianteRegistrado('logistica@estudiante.ipss.cl', '20777888', 'Técnico en Logística');
    $terminado = estudianteRegistrado('terminado@estudiante.ipss.cl', '20888999');
    $anterior = PeriodoAcademico::create([
        'anio' => 2026, 'trimestre' => 2, 'apertura_inscripcion' => '2026-04-01', 'cierre_inscripcion' => '2026-05-01',
        'fecha_inicio' => '2026-05-10', 'fecha_fin' => '2026-08-01', 'activo' => false,
    ]);
    crearSolicitud($terminado, Modalidad::CONVENCIONAL, Estado::APROBADA, $anterior);

    subirLista(planillaDeLista([
        ['12.345.678-9', 'Rut', 'Malo', '', 'rut.malo@estudiante.ipss.cl', ''],
        [rutDe('21000111'), 'Correo', 'Personal', '', 'persona@gmail.com', ''],
        [rutDe('20666777'), 'Ana', 'Otra', '', 'otra.ana@estudiante.ipss.cl', ''],
        [rutDe('20777888'), 'Otra', 'Carrera', '', 'logistica@estudiante.ipss.cl', ''],
        [rutDe('20888999'), 'Ya', 'Terminó', '', 'terminado@estudiante.ipss.cl', ''],
        [rutDe('21000222'), 'Bien', 'Escrito', '', 'bien@estudiante.ipss.cl', ''],
        [rutDe('21000222'), 'Bien', 'Repetido', '', 'repetido@estudiante.ipss.cl', ''],
        [rutDe('21000333'), '', 'Sin Nombre', '', 'sin.nombre@estudiante.ipss.cl', ''],
        [rutDe('21000444'), 'Título', 'Raro', '', 'titulo@estudiante.ipss.cl', 'magíster'],
    ]));

    $omitidos = session('lista_resultado.omitidos');

    expect(session('lista_resultado.inscritos'))->toHaveCount(1)
        ->and($omitidos)->toHaveCount(8)
        ->and($omitidos[0])->toBe('Línea 2 (Rut Malo): El RUT no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.')
        ->and($omitidos[1])->toContain('Línea 3 (Correo Personal): el correo debe ser el institucional de estudiante')
        ->and($omitidos[2])->toContain('el RUT ya está registrado con el correo ana@estudiante.ipss.cl')
        ->and($omitidos[3])->toContain('está registrado en Técnico en Logística')
        ->and($omitidos[4])->toContain('ya aprobó su práctica para el título final')
        ->and($omitidos[5])->toBe('Línea 8 (Bien Repetido): el RUT ya aparece en la línea 7.')
        ->and($omitidos[6])->toBe('Línea 9 (Sin Nombre): falta el nombre.')
        ->and($omitidos[7])->toContain('en «Título» escribe «intermedio», «final» o déjalo en blanco');

    expect(Usuario::where('email', 'persona@gmail.com')->exists())->toBeFalse()
        ->and($terminado->solicitudes()->count())->toBe(1);

    $this->get(route('staff.teams.roster', ['periodo' => $this->periodo->id, 'carrera' => $this->informatica->id]))
        ->assertSee('No se inscribió (8)')
        ->assertSee('Línea 8 (Bien Repetido): el RUT ya aparece en la línea 7.');
});

test('the file must have the columns, and Excel files in Windows-1252 with commas are read', function () {
    subirLista(planillaDeLista([['x', 'y']], encabezados: ['RUT', 'Nombre completo']))
        ->assertSessionHasErrors(['lista' => 'Faltan las columnas «Nombres», «Apellido paterno», «Correo». La primera fila debe tener los encabezados: RUT; Nombres; Apellido paterno; Apellido materno; Correo; Título (descarga la plantilla).']);

    subirLista(planillaDeLista([]))->assertSessionHasErrors(['lista' => 'La planilla no tiene estudiantes: debe tener la fila de encabezados y una fila por estudiante.']);

    subirLista(UploadedFile::fake()->create('lista.xlsx', 10))->assertSessionHasErrors('lista');

    $contenido = mb_convert_encoding("correo,rut,nombres,apellido paterno\r\nmunoz@estudiante.ipss.cl,".str_replace('.', '', rutDe('21000555')).",José,Muñoz\r\n", 'Windows-1252', 'UTF-8');
    subirLista(UploadedFile::fake()->createWithContent('excel.csv', $contenido))->assertSessionHasNoErrors();

    expect(Usuario::where('email', 'munoz@estudiante.ipss.cl')->sole()->nombre_completo)->toBe('José Muñoz');
});

test('a finished period cannot receive the list', function () {
    $this->travelTo(now()->setDate(2026, 12, 21));

    subirLista(planillaDeLista([[rutDe('21000666'), 'Tarde', 'Mente', '', 'tarde@estudiante.ipss.cl', '']]))
        ->assertSessionHasErrors(['lista' => 'El periodo T3-2026 ya terminó: no se puede inscribir a nadie en su Taller.']);

    expect(Usuario::where('email', 'tarde@estudiante.ipss.cl')->exists())->toBeFalse();
});

test('the student with a basic account completes the profile and then sees the panel', function () {
    subirLista(planillaDeLista([[rutDe('20111222'), 'Tomás', 'Fuentes', '', 'tomas@estudiante.ipss.cl', '']]));
    $usuario = Usuario::where('email', 'tomas@estudiante.ipss.cl')->firstOrFail();
    $comuna = Comuna::factory()->create(['nombre' => 'Santiago']);

    $this->actingAs($usuario)->get(route('student.team.show'))->assertRedirect(route('student.complete-profile'));

    Volt::test('pages.estudiante.completar-perfil')
        ->assertSet('fichaBasica', true)
        ->assertSet('rut', RutChileno::normalizar(rutDe('20111222')))
        ->assertSet('carrera_id', (string) $this->informatica->id)
        ->assertSee('Coordinación te inscribió en el Taller de Integración')
        ->set('telefono', '+56 9 1234 5678')
        ->set('direccion', 'Calle Prueba 123')
        ->set('comuna_id', (string) $comuna->id)
        ->set('anio_ingreso', '2023')
        ->call('guardar')
        ->assertHasNoErrors()
        ->assertRedirect(route('student.dashboard', absolute: false));

    expect(Estudiante::where('usuario_id', $usuario->id)->count())->toBe(1)
        ->and($usuario->estudiante()->first()->perfilCompleto())->toBeTrue();

    $this->get(route('student.team.show'))->assertOk()->assertSee('Coordinación te inscribió de oficio en la Clínica Tecnológica');
});

test('staff can fix the RUT of a basic account leaving the contact data blank', function () {
    subirLista(planillaDeLista([[rutDe('20111222'), 'Tomás', 'Fuentes', '', 'tomas@estudiante.ipss.cl', '']]));
    $usuario = Usuario::where('email', 'tomas@estudiante.ipss.cl')->firstOrFail();
    $this->actingAs($this->coordinador)
        ->get(route('staff.students.edit', $usuario))
        ->assertOk()
        ->assertSee('Ficha básica: el estudiante aún no completa su perfil.');

    $this->put(route('staff.students.update', $usuario), [
        'rut' => rutDe('20111333'),
        'carrera_id' => $this->informatica->id,
        'anio_ingreso' => '',
        'telefono' => '',
        'direccion' => '',
        'comuna_id' => '',
    ])->assertSessionHasNoErrors();

    expect($usuario->estudiante()->first()->rut)->toBe(RutChileno::normalizar(rutDe('20111333')));
});
