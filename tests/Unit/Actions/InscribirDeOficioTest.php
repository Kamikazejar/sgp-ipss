<?php

use App\Actions\InscribirDeOficio;
use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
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
use App\Support\ListaTaller;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;

/*
| Inscripción de oficio en el Taller de Integración desde la lista que sube Coordinación
| (app/Actions/InscribirDeOficio; HU-05, RF_13). Las filas llegan como las deja ListaTaller::leer.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Notification::fake();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));

    $this->inscribir = app(InscribirDeOficio::class);
    $this->coordinador = coordinadorDe('Ingeniería en Informática');
    $this->informatica = Carrera::where('nombre', 'Ingeniería en Informática')->firstOrFail();
});

function rutValido(string $cuerpo): string
{
    return $cuerpo.'-'.RutChileno::digitoVerificador($cuerpo);
}

/** Una fila de la lista del Taller, como la entrega ListaTaller::leer. */
function filaDelTaller(int $linea, array $datos = []): array
{
    return [
        'linea' => $linea,
        'rut' => rutValido((string) (20000000 + $linea)),
        'nombre' => 'Persona',
        'apellido_paterno' => 'Línea'.$linea,
        'apellido_materno' => 'Prueba',
        'email' => "linea{$linea}@estudiante.ipss.cl",
        'titulo' => '',
        ...$datos,
    ];
}

/** Estudiante con cuenta y ficha cuyo correo es el institucional, para que la fila lo encuentre. */
function estudianteInstitucional(string $nombre, string $correo, string $carrera = 'Ingeniería en Informática'): Estudiante
{
    $estudiante = estudianteLlamado($nombre, carrera: $carrera);
    $estudiante->usuario->update(['email' => $correo]);

    return $estudiante->fresh(['usuario']);
}

function periodoT2(): PeriodoAcademico
{
    return PeriodoAcademico::create([
        'anio' => 2026,
        'trimestre' => 2,
        'fecha_inicio' => '2026-06-01',
        'fecha_fin' => '2026-08-31',
        'apertura_inscripcion' => '2026-04-01',
        'cierre_inscripcion' => '2026-05-15',
        'activo' => true,
    ]);
}

test('inscribe de oficio en la Clínica a quien no tiene solicitud: con cuenta nueva, con ficha básica o con su cuenta', function () {
    $sinFicha = usuarioConRol(Rol::ESTUDIANTE);
    $sinFicha->update(['email' => 'beto@estudiante.ipss.cl']);
    $conCuenta = estudianteInstitucional('Carla', 'carla@estudiante.ipss.cl');

    $resultado = ($this->inscribir)(periodoT3(), $this->informatica, $this->coordinador, [
        filaDelTaller(2, ['rut' => '20.000.020-k', 'nombre' => 'Ana', 'email' => 'ana@estudiante.ipss.cl', 'titulo' => 'intermedio']),
        filaDelTaller(3, ['email' => 'beto@estudiante.ipss.cl']),
        filaDelTaller(4, ['rut' => $conCuenta->rut, 'email' => 'carla@estudiante.ipss.cl']),
    ]);

    $ana = Usuario::where('email', 'ana@estudiante.ipss.cl')->with('estudiante')->sole();
    $solicitudes = Solicitud::with(['modalidad', 'ultimoHistorial.estado'])->orderBy('id')->get();

    // El RUT se guarda normalizado: «20.000.020-k» → «20000020-K».
    expect($ana->estudiante->rut)->toBe('20000020-K')
        ->and(array_column($resultado['inscritos'], 'cuenta'))->toBe([InscribirDeOficio::CUENTA_NUEVA, InscribirDeOficio::FICHA_BASICA, InscribirDeOficio::CUENTA_EXISTENTE])
        ->and($resultado['inscritos'][0])->toBe(['nombre' => 'Ana Línea2 Prueba', 'rut' => $ana->estudiante->rut, 'folio' => $solicitudes[0]->folio, 'cuenta' => 'nueva'])
        ->and($resultado['conSolicitud'])->toBe([])
        ->and($resultado['omitidos'])->toBe([])
        ->and($resultado['avisosFallidos'])->toBe(0)
        // La cuenta nueva no tiene contraseña: la crea con «¿Olvidaste tu contraseña?».
        ->and($ana->password)->toBeNull()
        ->and($ana->tieneRol(Rol::ESTUDIANTE))->toBeTrue()
        ->and($ana->estudiante->carrera_id)->toBe($this->informatica->id)
        ->and($sinFicha->fresh()->estudiante->rut)->toBe(rutValido('20000003'))
        ->and($solicitudes)->toHaveCount(3)
        ->and($solicitudes->every(fn (Solicitud $solicitud) => $solicitud->modalidad->codigo === Modalidad::CLINICA
            && $solicitud->estado_actual->codigo === Estado::APROBADA
            && $solicitud->ultimoHistorial->comentario === Solicitud::COMENTARIO_DE_OFICIO
            && $solicitud->ultimoHistorial->usuario_id === $this->coordinador->id
            && $solicitud->fecha_inicio_practica->toDateString() === '2026-10-05'))->toBeTrue()
        // Solo Ana pidió el título intermedio, y su carrera lo otorga.
        ->and($solicitudes->pluck('titulo_intermedio')->all())->toBe([true, false, false])
        ->and(BitacoraAuditoria::where('accion', 'inscribir_de_oficio')->count())->toBe(3);

    Notification::assertSentTo([$ana, $sinFicha, $conCuenta->usuario], InscripcionDeOficio::class);
});

test('no toca a quien ya tiene su solicitud del periodo y explica por qué no inscribe a los bloqueados', function () {
    $t2 = periodoT2();
    $conSolicitud = estudianteInstitucional('Ana', 'ana@estudiante.ipss.cl');
    $enCurso = crearSolicitud($conSolicitud, Modalidad::CONVENCIONAL, Estado::EN_REVISION);
    $aprobado = estudianteInstitucional('Beto', 'beto@estudiante.ipss.cl');
    $final = crearSolicitud($aprobado, Modalidad::CLINICA, Estado::APROBADA, $t2);
    $abierto = estudianteInstitucional('Carla', 'carla@estudiante.ipss.cl');
    $deOtroPeriodo = crearSolicitud($abierto, Modalidad::CLINICA, Estado::EN_REVISION, $t2);
    $conIntermedio = estudianteInstitucional('Dani', 'dani@estudiante.ipss.cl');
    $intermedio = crearSolicitud($conIntermedio, Modalidad::CLINICA, Estado::APROBADA, $t2);
    $intermedio->update(['titulo_intermedio' => true]);

    $resultado = ($this->inscribir)(periodoT3(), $this->informatica, $this->coordinador, [
        filaDelTaller(2, ['rut' => $conSolicitud->rut, 'email' => 'ana@estudiante.ipss.cl']),
        filaDelTaller(3, ['rut' => $aprobado->rut, 'email' => 'beto@estudiante.ipss.cl']),
        filaDelTaller(4, ['rut' => $abierto->rut, 'email' => 'carla@estudiante.ipss.cl']),
        filaDelTaller(5, ['rut' => $conIntermedio->rut, 'email' => 'dani@estudiante.ipss.cl', 'titulo' => 'intermedio']),
    ]);

    expect($resultado['inscritos'])->toBe([])
        ->and($resultado['conSolicitud'])->toBe([
            "Ana Prueba Taller: ya tiene su solicitud N.º {$enCurso->folio} (Taller de Integración + Práctica Convencional, «En revisión»).",
        ])
        ->and($resultado['omitidos'])->toBe([
            "Línea 3 (Beto Prueba Taller): ya aprobó su práctica para el título final (solicitud N.º {$final->folio}, periodo T2-2026).",
            "Línea 4 (Carla Prueba Taller): tiene la solicitud N.º {$deOtroPeriodo->folio} del periodo T2-2026 en «En revisión». Resuélvela antes de inscribirlo de oficio.",
            'Línea 5 (Dani Prueba Taller): ya tiene aprobada la práctica del título intermedio. Si cursa el Taller para el título final, escribe «final» en la columna «Título».',
        ])
        ->and(Solicitud::count())->toBe(4);

    Notification::assertNothingSent();
});

test('omite las filas con datos que no sirven o repetidos en la planilla, y dice por qué', function () {
    $resultado = ($this->inscribir)(periodoT3(), $this->informatica, $this->coordinador, [
        filaDelTaller(2, ['rut' => '', 'nombre' => 'Ana']),
        filaDelTaller(3, ['rut' => '12345678-9', 'nombre' => 'Beto']),
        filaDelTaller(4, ['nombre' => '', 'apellido_paterno' => '']),
        filaDelTaller(5, ['nombre' => 'Carla', 'email' => 'carla@gmail.com']),
        filaDelTaller(6, ['nombre' => 'Dani', 'email' => 'no-es-un-correo']),
        filaDelTaller(7, ['nombre' => 'Eli', 'titulo' => 'otro']),
        filaDelTaller(8, ['nombre' => 'Fabi', 'apellido_materno' => str_repeat('a', 256)]),
        filaDelTaller(9, ['nombre' => 'Gabi']),
        filaDelTaller(10, ['nombre' => 'Hugo', 'rut' => rutValido('20000009')]),
        filaDelTaller(11, ['nombre' => 'Iris', 'email' => 'linea9@estudiante.ipss.cl']),
    ]);

    expect($resultado['omitidos'])->toBe([
        'Línea 2 (Ana Línea2): falta el RUT.',
        'Línea 3 (Beto Línea3): El RUT no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.',
        'Línea 4: falta el nombre.',
        'Línea 5 (Carla Línea5): el correo debe ser el institucional de estudiante (@estudiante.ipss.cl).',
        'Línea 6 (Dani Línea6): el correo no es válido.',
        'Línea 7 (Eli Línea7): en «Título» escribe «intermedio», «final» o déjalo en blanco.',
        'Línea 8 (Fabi Línea8): el campo «Apellido materno» es demasiado largo.',
        'Línea 10 (Hugo Línea10): el RUT ya aparece en la línea 9.',
        'Línea 11 (Iris Línea11): el correo ya aparece en la línea 9.',
    ])
        ->and(array_column($resultado['inscritos'], 'nombre'))->toBe(['Gabi Línea9 Prueba']);
});

test('no inscribe si la fila choca con una cuenta que ya existe', function () {
    $otroCorreo = estudianteInstitucional('Ana', 'ana@estudiante.ipss.cl');
    $deLogistica = estudianteInstitucional('Beto', 'beto@estudiante.ipss.cl', 'Técnico en Logística');
    $desactivado = estudianteInstitucional('Carla', 'carla@estudiante.ipss.cl');
    $desactivado->usuario->update(['activo' => false]);
    $funcionario = coordinadorDe('Ingeniería en Informática');
    $funcionario->update(['email' => 'coordinacion@estudiante.ipss.cl']);
    $conFicha = estudianteInstitucional('Dani', 'dani@estudiante.ipss.cl');
    $registradoInactivo = usuarioConRol(Rol::ESTUDIANTE);
    $registradoInactivo->update(['email' => 'eli@estudiante.ipss.cl', 'activo' => false]);

    $resultado = ($this->inscribir)(periodoT3(), $this->informatica, $this->coordinador, [
        filaDelTaller(2, ['rut' => $otroCorreo->rut, 'email' => 'otro@estudiante.ipss.cl']),
        filaDelTaller(3, ['rut' => $deLogistica->rut, 'email' => 'beto@estudiante.ipss.cl']),
        filaDelTaller(4, ['rut' => $desactivado->rut, 'email' => 'carla@estudiante.ipss.cl']),
        filaDelTaller(5, ['email' => 'coordinacion@estudiante.ipss.cl']),
        filaDelTaller(6, ['email' => 'dani@estudiante.ipss.cl']),
        filaDelTaller(7, ['email' => 'eli@estudiante.ipss.cl']),
    ]);

    $desactivada = 'su cuenta está desactivada: la reactiva Administración, en «Estudiantes», y después se vuelve a subir la lista.';

    expect($resultado['omitidos'])->toBe([
        'Línea 2 (Persona Línea2): el RUT ya está registrado con el correo ana@estudiante.ipss.cl: corrige la fila o la cuenta.',
        'Línea 3 (Persona Línea3): está registrado en Técnico en Logística: si es un error, corrige su carrera en «Estudiantes»; si no, súbelo en la lista de esa carrera.',
        "Línea 4 (Persona Línea4): {$desactivada}",
        'Línea 5 (Persona Línea5): el correo es de una cuenta que no es de estudiante.',
        "Línea 6 (Persona Línea6): el correo ya está registrado con el RUT {$conFicha->rut}: corrige la fila o la cuenta.",
        "Línea 7 (Persona Línea7): {$desactivada}",
    ])
        ->and($resultado['inscritos'])->toBe([])
        ->and(Estudiante::count())->toBe(4);
});

test('en una carrera sin título intermedio, la fila no puede pedirlo', function () {
    $logistica = Carrera::where('nombre', 'Técnico en Logística')->firstOrFail();

    $resultado = ($this->inscribir)(periodoT3(), $logistica, coordinadorDe('Técnico en Logística'), [
        filaDelTaller(2, ['titulo' => 'intermedio']),
        filaDelTaller(3, ['titulo' => 'final']),
    ]);

    expect($resultado['omitidos'])->toBe(['Línea 2 (Persona Línea2): Técnico en Logística no otorga título intermedio: deja «Título» en blanco o escribe «final».'])
        ->and($resultado['inscritos'])->toHaveCount(1);
});

test('terminado el periodo, no inscribe a nadie', function () {
    $this->travelTo(now()->setDate(2026, 12, 21));

    expect(errorDeValidacion(ListaTaller::ERROR, fn () => ($this->inscribir)(periodoT3(), $this->informatica, $this->coordinador, [filaDelTaller(2)])))
        ->toBe('El periodo T3-2026 ya terminó: no se puede inscribir a nadie en su Taller.')
        ->and(Solicitud::count())->toBe(0);
});

test('si el correo del aviso falla, la inscripción queda y se cuenta el aviso fallido', function () {
    Notification::swap(new ChannelManager(app()));
    Exceptions::fake();
    config(['mail.default' => 'no-existe']);

    $resultado = ($this->inscribir)(periodoT3(), $this->informatica, $this->coordinador, [filaDelTaller(2), filaDelTaller(3)]);

    expect($resultado['avisosFallidos'])->toBe(2)
        ->and($resultado['inscritos'])->toHaveCount(2)
        ->and(Notificacion::where('canal', Notificacion::CANAL_CORREO)->pluck('estado_envio')->unique()->all())->toBe([Notificacion::ENVIO_ERROR]);

    Exceptions::assertReported(InvalidArgumentException::class);
});
