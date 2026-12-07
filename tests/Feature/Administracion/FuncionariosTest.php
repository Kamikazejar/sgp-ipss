<?php

use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\AlcanceFuncionarios;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();

    $this->admin = usuarioConRol(Rol::ADMINISTRADOR);
    $this->director = funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática', 'Técnico en Programación y Análisis de Sistemas');
});

function idRol(string $nombre): int
{
    return Rol::where('nombre', $nombre)->value('id');
}

function idCarrera(string $nombre): int
{
    return Carrera::where('nombre', $nombre)->value('id');
}

function datosDeFuncionario(array $cambios = []): array
{
    return [
        'email' => 'nueva.coordinadora@ipss.cl',
        'nombre' => 'Ana María',
        'apellido_paterno' => 'Rojas',
        'apellido_materno' => 'Soto',
        'roles' => [idRol(Rol::COORDINADOR)],
        'carreras' => [idCarrera('Ingeniería en Informática')],
        'password' => 'contrasena-inicial',
        'password_confirmation' => 'contrasena-inicial',
        ...$cambios,
    ];
}

function registrarFuncionario(Usuario $quien, array $datos): TestResponse
{
    return test()->actingAs($quien)
        ->from(route('staff.members.create'))
        ->post(route('staff.members.store'), $datos);
}

function editarFuncionario(Usuario $quien, Usuario $persona, array $datos): TestResponse
{
    return test()->actingAs($quien)
        ->from(route('staff.members.edit', $persona))
        ->put(route('staff.members.update', $persona), $datos);
}

/** @return list<string> */
function carrerasDe(Usuario $persona): array
{
    return $persona->carrerasACargo()->orderBy('carreras.nombre')->pluck('carreras.nombre')->all();
}

/** @return list<string> */
function rolesDe(Usuario $persona): array
{
    return $persona->roles()->orderBy('roles.id')->pluck('roles.nombre')->all();
}

/** Coordinación con la casilla de funcionarios, pero sin la de aprobar o rechazar. */
function coordinacionQueGestionaSinResolver(): Usuario
{
    $coordinacion = Rol::where('nombre', Rol::COORDINADOR)->firstOrFail();
    $coordinacion->permisos()->detach(Permiso::where('nombre', Permiso::SOLICITUDES_RESOLVER)->value('id'));
    $coordinacion->permisos()->attach(Permiso::where('nombre', Permiso::FUNCIONARIOS_GESTIONAR)->value('id'));

    return coordinadorDe('Ingeniería en Informática');
}

test('entra quien tiene la casilla: de inicio, dirección y administración', function () {
    $this->actingAs($this->director)->get(route('staff.members.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('staff.members.index'))->assertOk();

    $coordinadora = coordinadorDe('Ingeniería en Informática');
    $this->actingAs($coordinadora)->get(route('staff.members.index'))->assertForbidden();
    $this->actingAs($coordinadora)->post(route('staff.members.store'), datosDeFuncionario())->assertForbidden();
    $this->actingAs(crearEstudiante()->usuario)->get(route('staff.members.index'))->assertForbidden();

    // Menú y tarjeta del panel, solo con la casilla.
    $this->actingAs($this->director)->get(route('staff.dashboard'))
        ->assertSee(route('staff.members.index'))
        ->assertSee('› Funcionarios', false);
    $this->actingAs($coordinadora)->get(route('staff.dashboard'))->assertDontSee(route('staff.members.index'));

    // Marcar la casilla a Coordinación le da el acceso, sin tocar el código.
    Rol::where('nombre', Rol::COORDINADOR)->firstOrFail()->permisos()
        ->attach(Permiso::where('nombre', Permiso::FUNCIONARIOS_GESTIONAR)->value('id'));

    $this->actingAs($coordinadora->fresh())->get(route('staff.members.index'))->assertOk();
});

test('sin sesión, lleva al inicio de sesión', function () {
    $this->get(route('staff.members.index'))->assertRedirect(route('login'));
});

test('un rol con solo la casilla de funcionarios ve su tarjeta y no el aviso de sin funciones', function () {
    $secretaria = Rol::create(['nombre' => 'secretaria', 'descripcion' => 'Secretaría académica']);
    $secretaria->permisos()->attach(Permiso::where('nombre', Permiso::FUNCIONARIOS_GESTIONAR)->value('id'));

    $this->actingAs(funcionarioDe('secretaria', 'Ingeniería en Informática'))
        ->get(route('staff.dashboard'))
        ->assertSee('› Funcionarios', false)
        ->assertDontSee('Sin funciones asignadas')
        ->assertDontSee(route('staff.practices.index'));
});

test('el director ve solo a los funcionarios activos de sus carreras', function () {
    $deInformatica = coordinadorDe('Ingeniería en Informática');
    $deLogistica = coordinadorDe('Técnico en Logística');
    $desactivada = coordinadorDe('Ingeniería en Informática');
    $desactivada->update(['activo' => false]);
    $administradoraConCarrera = funcionarioDe(Rol::ADMINISTRADOR, 'Ingeniería en Informática');
    $estudiante = crearEstudiante()->usuario;

    $this->actingAs($this->director)
        ->get(route('staff.members.index'))
        ->assertSee('Funcionarios activos de las carreras a tu cargo.')
        ->assertSee($deInformatica->email)
        ->assertSee($this->director->email)
        ->assertSee('(tú)')
        ->assertDontSee($deLogistica->email)
        ->assertDontSee($desactivada->email)
        ->assertDontSee($administradoraConCarrera->email)
        ->assertDontSee($this->admin->email)
        ->assertDontSee($estudiante->email)
        // Sin filtro de cuentas ni opción de desactivar.
        ->assertDontSee('name="estado"', false);
});

test('el administrador ve a todos y filtra las cuentas desactivadas', function () {
    $deLogistica = coordinadorDe('Técnico en Logística');
    $desactivada = coordinadorDe('Ingeniería en Informática');
    $desactivada->update(['activo' => false]);
    $estudiante = crearEstudiante()->usuario;

    $this->actingAs($this->admin)
        ->get(route('staff.members.index'))
        ->assertSee($deLogistica->email)
        ->assertSee($this->director->email)
        ->assertSee($this->admin->email)
        ->assertDontSee($desactivada->email)
        ->assertDontSee($estudiante->email);

    $this->actingAs($this->admin)
        ->get(route('staff.members.index', ['estado' => 'desactivados']))
        ->assertSee($desactivada->email)
        ->assertSee('Desactivada')
        ->assertDontSee($deLogistica->email);

    $this->actingAs($this->admin)
        ->get(route('staff.members.index', ['estado' => 'todos']))
        ->assertSee($desactivada->email)
        ->assertSee($deLogistica->email);

    // El director no puede pedir las desactivadas.
    $this->actingAs($this->director)
        ->get(route('staff.members.index', ['estado' => 'desactivados']))
        ->assertDontSee($desactivada->email);
});

test('la búsqueda y los filtros', function () {
    $rojas = coordinadorDe('Ingeniería en Informática');
    $rojas->update(['nombre' => 'Ana', 'apellido_paterno' => 'Rojas', 'email' => 'ana.rojas@ipss.cl']);
    $otra = coordinadorDe('Técnico en Programación y Análisis de Sistemas');

    $this->actingAs($this->director)
        ->get(route('staff.members.index', ['buscar' => 'ana roj']))
        ->assertSee('ana.rojas@ipss.cl')
        ->assertDontSee($otra->email);

    $this->actingAs($this->director)
        ->get(route('staff.members.index', ['buscar' => 'rojas@ipss']))
        ->assertSee('ana.rojas@ipss.cl');

    $this->actingAs($this->director)
        ->get(route('staff.members.index', ['carrera' => idCarrera('Técnico en Programación y Análisis de Sistemas')]))
        ->assertSee($otra->email)
        ->assertDontSee('ana.rojas@ipss.cl');

    $this->actingAs($this->director)
        ->get(route('staff.members.index', ['rol' => idRol(Rol::DIRECTOR)]))
        ->assertSee($this->director->email)
        ->assertDontSee($otra->email);

    // Un filtro que no corresponde se ignora: una carrera ajena o un rol que no existe.
    $this->actingAs($this->director)
        ->get(route('staff.members.index', ['carrera' => idCarrera('Técnico en Logística'), 'rol' => 99999]))
        ->assertOk()
        ->assertSee($otra->email)
        ->assertSee('ana.rojas@ipss.cl');
});

test('el formulario del director ofrece solo sus carreras', function () {
    $this->actingAs($this->director)
        ->get(route('staff.members.create'))
        ->assertOk()
        ->assertSee('Ingeniería en Informática')
        ->assertSee('Técnico en Programación y Análisis de Sistemas')
        ->assertDontSee('Técnico en Logística')
        ->assertSee('name="roles[]" value="'.idRol(Rol::COORDINADOR).'"', false)
        ->assertDontSee('name="roles[]" value="'.idRol(Rol::ADMINISTRADOR).'"', false)
        ->assertDontSee('name="roles[]" value="'.idRol(Rol::ESTUDIANTE).'"', false)
        ->assertSee('name="password"', false);
});

test('el director registra a un funcionario en sus carreras', function () {
    registrarFuncionario($this->director, datosDeFuncionario([
        'email' => '  Nueva.Coordinadora@IPSS.cl ',
        'nombre' => '  Ana   María ',
    ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.members.index'))
        ->assertSessionHas('funcionarios_resultado', [
            'titulo' => 'Se registró a Ana María Rojas Soto.',
            'detalle' => ['Ya puede ingresar con nueva.coordinadora@ipss.cl y la contraseña inicial que escribiste. Podrá cambiarla en «Mi perfil».'],
        ]);

    $persona = Usuario::where('email', 'nueva.coordinadora@ipss.cl')->sole();

    expect($persona)
        ->nombre->toBe('Ana María')
        ->activo->toBeTrue()
        ->ultimo_acceso->toBeNull()
        ->and(Hash::check('contrasena-inicial', $persona->password))->toBeTrue()
        ->and(rolesDe($persona))->toBe([Rol::COORDINADOR])
        ->and(carrerasDe($persona))->toBe(['Ingeniería en Informática'])
        ->and($persona->carrerasACargo()->sole()->pivot->cargo)->toBe(Rol::COORDINADOR)
        ->and(BitacoraAuditoria::where('accion', 'registrar_funcionario')->sole())
        ->usuario_id->toBe($this->director->id)
        ->registro_id->toBe($persona->id)
        ->detalle->toBe([
            'correo' => 'nueva.coordinadora@ipss.cl',
            'roles' => [Rol::COORDINADOR],
            'carreras' => ['Ingeniería en Informática'],
        ]);

    // Ya trabaja: ve las solicitudes de su carrera.
    $this->actingAs($persona)->get(route('staff.practices.index'))->assertOk();
});

test('el correo debe ser de funcionario y no estar registrado', function (string $email, string $mensaje) {
    Usuario::factory()->create(['email' => 'existente@ipss.cl']);

    registrarFuncionario($this->director, datosDeFuncionario(['email' => $email]))
        ->assertSessionHasErrors(['email' => $mensaje]);

    expect(Usuario::where('nombre', 'Ana María')->exists())->toBeFalse();
})->with([
    'de estudiante' => ['alguien@estudiante.ipss.cl', 'Usa el correo institucional de funcionario, que termina en @ipss.cl. Los correos @estudiante.ipss.cl son de estudiantes.'],
    'de otro dominio' => ['alguien@gmail.com', 'Usa el correo institucional de funcionario, que termina en @ipss.cl. Los correos @estudiante.ipss.cl son de estudiantes.'],
    'no es un correo' => ['alguien', 'Escribe un correo válido.'],
    'ya registrado' => ['existente@ipss.cl', 'Ya existe una cuenta con este correo. Si no aparece en tu lista, está a cargo de otras carreras: pídele a Administración que le asigne las tuyas.'],
]);

test('el director no asigna carreras ajenas ni el rol de administrador', function () {
    $mensaje = 'Marcaste algo que no puedes asignar. Recarga la página e inténtalo de nuevo.';

    registrarFuncionario($this->director, datosDeFuncionario(['carreras' => [idCarrera('Técnico en Logística')]]))
        ->assertSessionHasErrors(['carreras.0' => $mensaje]);

    registrarFuncionario($this->director, datosDeFuncionario(['roles' => [idRol(Rol::ADMINISTRADOR)]]))
        ->assertSessionHasErrors(['roles.0' => $mensaje]);

    registrarFuncionario($this->director, datosDeFuncionario(['roles' => [idRol(Rol::ESTUDIANTE)]]))
        ->assertSessionHasErrors(['roles.0' => $mensaje]);

    expect(Usuario::where('email', 'nueva.coordinadora@ipss.cl')->exists())->toBeFalse();
});

test('no da roles con permisos que no tiene, ni cambia a quien tiene más', function () {
    $gestora = coordinacionQueGestionaSinResolver();

    $this->actingAs($gestora)
        ->get(route('staff.members.create'))
        ->assertSee('name="roles[]" value="'.idRol(Rol::COORDINADOR).'"', false)
        ->assertDontSee('name="roles[]" value="'.idRol(Rol::DIRECTOR).'"', false);

    registrarFuncionario($gestora, datosDeFuncionario(['roles' => [idRol(Rol::DIRECTOR)]]))
        ->assertSessionHasErrors(['roles.0']);

    // El director tiene «aprobar o rechazar», que ella no tiene.
    $this->actingAs($gestora)
        ->get(route('staff.members.index'))
        ->assertSee($this->director->email)
        ->assertSee('Tiene permisos que tú no tienes.')
        ->assertDontSee(route('staff.members.edit', $this->director));

    $this->actingAs($gestora)->get(route('staff.members.edit', $this->director))->assertForbidden();
    editarFuncionario($gestora, $this->director, ['roles' => [idRol(Rol::COORDINADOR)], 'carreras' => []])->assertForbidden();

    expect(rolesDe($this->director))->toBe([Rol::DIRECTOR]);
});

test('hay que marcar al menos un rol y una carrera', function () {
    registrarFuncionario($this->director, datosDeFuncionario(['roles' => []]))
        ->assertSessionHasErrors(['roles' => 'Marca al menos un rol.']);

    registrarFuncionario($this->director, datosDeFuncionario(['carreras' => []]))
        ->assertSessionHasErrors(['carreras' => 'Marca al menos una carrera: sin carreras no verá ninguna solicitud.']);
});

test('la contraseña inicial es obligatoria y se confirma', function () {
    registrarFuncionario($this->director, datosDeFuncionario(['password' => '', 'password_confirmation' => '']))
        ->assertSessionHasErrors(['password' => 'Escribe una contraseña inicial.']);

    registrarFuncionario($this->director, datosDeFuncionario(['password_confirmation' => 'otra-distinta']))
        ->assertSessionHasErrors(['password' => 'La confirmación no coincide con la contraseña.']);

    registrarFuncionario($this->director, datosDeFuncionario(['password' => 'corta', 'password_confirmation' => 'corta']))
        ->assertSessionHasErrors(['password' => 'La contraseña debe tener al menos 8 caracteres.']);
});

test('con ingreso de Microsoft no hay contraseña inicial', function () {
    conIngresoLocal(false);

    $this->actingAs($this->director)
        ->get(route('staff.members.create'))
        ->assertDontSee('name="password"', false)
        ->assertSee('La persona ingresará con su cuenta de Microsoft');

    registrarFuncionario($this->director, datosDeFuncionario(['password' => '', 'password_confirmation' => '']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('funcionarios_resultado.detalle', ['Ingresará con su cuenta de Microsoft (nueva.coordinadora@ipss.cl).']);

    expect(Usuario::where('email', 'nueva.coordinadora@ipss.cl')->sole()->password)->toBeNull();
});

test('el administrador da el rol de administrador a otra persona, sin carreras', function () {
    registrarFuncionario($this->admin, datosDeFuncionario([
        'email' => 'soporte.dos@ipss.cl',
        'roles' => [idRol(Rol::ADMINISTRADOR)],
        'carreras' => [],
    ]))->assertSessionHasNoErrors();

    $persona = Usuario::where('email', 'soporte.dos@ipss.cl')->sole();

    expect($persona->esAdministrador())->toBeTrue()
        ->and(carrerasDe($persona))->toBe([]);

    $this->actingAs($persona)->get(route('admin.roles.index'))->assertOk();

    // El administrador también registra en cualquier carrera.
    registrarFuncionario($this->admin, datosDeFuncionario(['carreras' => [idCarrera('Técnico en Logística')]]))
        ->assertSessionHasNoErrors();
});

test('al editar, cambia los roles y las carreras de quien está solo en sus carreras', function () {
    $persona = funcionarioDe(Rol::COORDINADOR, 'Ingeniería en Informática');

    editarFuncionario($this->director, $persona, [
        'roles' => [idRol(Rol::DIRECTOR)],
        'carreras' => [idCarrera('Técnico en Programación y Análisis de Sistemas'), idCarrera('Ingeniería en Informática')],
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.members.edit', $persona))
        ->assertSessionHas('funcionarios_resultado.detalle', [
            'Roles: se agregó «Dirección de carrera»; se quitó «Coordinación académica».',
            'Carreras: se agregó «Técnico en Programación y Análisis de Sistemas».',
        ]);

    expect(rolesDe($persona))->toBe([Rol::DIRECTOR])
        ->and(carrerasDe($persona))->toBe(['Ingeniería en Informática', 'Técnico en Programación y Análisis de Sistemas'])
        ->and($persona->carrerasACargo()->pluck('cargo')->unique()->all())->toBe([Rol::DIRECTOR])
        ->and(BitacoraAuditoria::where('accion', 'editar_funcionario')->sole()->detalle)->toBe([
            'correo' => $persona->email,
            'roles' => ['antes' => ['Coordinación académica'], 'despues' => ['Dirección de carrera']],
            'carreras' => [
                'antes' => ['Ingeniería en Informática'],
                'despues' => ['Ingeniería en Informática', 'Técnico en Programación y Análisis de Sistemas'],
            ],
        ]);

    // Sin cambios, lo avisa y no escribe en la bitácora.
    editarFuncionario($this->director, $persona, [
        'roles' => [idRol(Rol::DIRECTOR)],
        'carreras' => [idCarrera('Técnico en Programación y Análisis de Sistemas'), idCarrera('Ingeniería en Informática')],
    ])->assertSessionHas('funcionarios_resultado', ['titulo' => 'No había cambios que guardar.', 'detalle' => []]);

    expect(BitacoraAuditoria::where('accion', 'editar_funcionario')->count())->toBe(1);
});

test('si también está a cargo de carreras ajenas, conserva sus roles y esas carreras', function () {
    // Los roles valen en todas sus carreras: cambiarlos aquí también los cambiaría en Logística.
    $persona = funcionarioDe(Rol::COORDINADOR, 'Ingeniería en Informática', 'Técnico en Logística');

    $this->actingAs($this->director)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('No puedes cambiarle los roles: también está a cargo de')
        ->assertSee('«Técnico en Logística».', false)
        ->assertSee('pídeselo a Administración')
        ->assertDontSee('name="roles[]"', false)
        ->assertSee('name="carreras[]"', false)
        ->assertSee('También está a cargo de «Técnico en Logística»');

    // Aunque lleguen roles, no se tocan; sus carreras sí cambian.
    editarFuncionario($this->director, $persona, [
        'roles' => [idRol(Rol::DIRECTOR)],
        'carreras' => [idCarrera('Técnico en Programación y Análisis de Sistemas'), idCarrera('Ingeniería en Informática')],
    ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('funcionarios_resultado.detalle', [
            'Carreras: se agregó «Técnico en Programación y Análisis de Sistemas».',
        ]);

    expect(rolesDe($persona))->toBe([Rol::COORDINADOR])
        ->and(carrerasDe($persona))->toBe(['Ingeniería en Informática', 'Técnico en Logística', 'Técnico en Programación y Análisis de Sistemas'])
        ->and(BitacoraAuditoria::where('accion', 'editar_funcionario')->sole()->detalle)->not->toHaveKey('roles');

    // Sin roles en el formulario, también guarda.
    editarFuncionario($this->director, $persona, ['carreras' => [idCarrera('Ingeniería en Informática')]])
        ->assertSessionHasNoErrors();

    expect(rolesDe($persona))->toBe([Rol::COORDINADOR])
        ->and(carrerasDe($persona))->toBe(['Ingeniería en Informática', 'Técnico en Logística']);

    // Administración sí le cambia los roles.
    $this->actingAs($this->admin)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('name="roles[]"', false)
        ->assertDontSee('No puedes cambiarle los roles');

    editarFuncionario($this->admin, $persona, [
        'roles' => [idRol(Rol::DIRECTOR)],
        'carreras' => [idCarrera('Ingeniería en Informática'), idCarrera('Técnico en Logística')],
    ])->assertSessionHasNoErrors();

    expect(rolesDe($persona))->toBe([Rol::DIRECTOR]);

    // Si deja de estar en carreras ajenas, el director vuelve a cambiarle los roles.
    $persona->carrerasACargo()->detach(idCarrera('Técnico en Logística'));

    $this->actingAs($this->director)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('name="roles[]"', false)
        ->assertDontSee('No puedes cambiarle los roles');
});

test('si le quita todas sus carreras, deja de verlo', function () {
    $persona = funcionarioDe(Rol::COORDINADOR, 'Ingeniería en Informática', 'Técnico en Logística');

    editarFuncionario($this->director, $persona, ['roles' => [idRol(Rol::COORDINADOR)], 'carreras' => []])
        ->assertRedirect(route('staff.members.index'))
        ->assertSessionHas('funcionarios_resultado.detalle', [
            'Carreras: se quitó «Ingeniería en Informática».',
            'Ya no está a cargo de tus carreras, así que deja de aparecer en tu lista.',
        ]);

    expect(carrerasDe($persona))->toBe(['Técnico en Logística']);

    // Pero no lo deja sin carreras ni sin roles.
    $soloInformatica = coordinadorDe('Ingeniería en Informática');

    editarFuncionario($this->director, $soloInformatica, ['roles' => [idRol(Rol::COORDINADOR)], 'carreras' => []])
        ->assertSessionHasErrors(['carreras' => 'Marca al menos una carrera: sin carreras no verá ninguna solicitud.']);

    editarFuncionario($this->director, $soloInformatica, ['carreras' => [idCarrera('Ingeniería en Informática')]])
        ->assertSessionHasErrors(['roles' => 'Marca al menos un rol.']);
});

test('el nombre y la contraseña inicial se corrigen solo mientras la cuenta no se ha usado', function () {
    $persona = coordinadorDe('Ingeniería en Informática');
    $persona->update(['nombre' => 'Ana Maria', 'apellido_paterno' => 'Rojaz', 'apellido_materno' => null]);
    $base = ['roles' => [idRol(Rol::COORDINADOR)], 'carreras' => [idCarrera('Ingeniería en Informática')]];

    $this->actingAs($this->director)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('Esta persona aún no ha ingresado a la plataforma')
        ->assertSee('name="nombre"', false)
        ->assertSee('name="password"', false);

    editarFuncionario($this->director, $persona, [
        ...$base,
        'nombre' => 'Ana María',
        'apellido_paterno' => 'Rojas',
        'apellido_materno' => '',
        'password' => 'contrasena-nueva',
        'password_confirmation' => 'contrasena-nueva',
    ])->assertSessionHas('funcionarios_resultado.detalle', [
        'Nombre corregido: antes «Ana Maria Rojaz».',
        'Se cambió la contraseña inicial.',
    ]);

    $persona->refresh();

    expect($persona->nombre_completo)->toBe('Ana María Rojas')
        ->and(Hash::check('contrasena-nueva', $persona->password))->toBeTrue();

    // Entra una vez: desde entonces, ni el nombre ni la contraseña se cambian aquí.
    auth()->login($persona);
    auth()->logout();

    $this->actingAs($this->director)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('Último ingreso:')
        ->assertDontSee('name="nombre"', false)
        ->assertDontSee('name="password"', false);

    editarFuncionario($this->director, $persona, [
        ...$base,
        'nombre' => 'Otro Nombre',
        'apellido_paterno' => 'Otro',
        'password' => 'contrasena-otra',
        'password_confirmation' => 'contrasena-otra',
    ])->assertSessionHas('funcionarios_resultado.titulo', 'No había cambios que guardar.');

    $persona->refresh();

    expect($persona->nombre_completo)->toBe('Ana María Rojas')
        ->and(Hash::check('contrasena-nueva', $persona->password))->toBeTrue();
});

test('al ingresar se anota el último acceso, sin marcar la cuenta como modificada', function () {
    $persona = coordinadorDe('Ingeniería en Informática');
    $modificada = $persona->updated_at;

    $this->travel(2)->hours();
    auth()->login($persona);

    $persona->refresh();

    expect($persona->ultimo_acceso)->not->toBeNull()
        ->and($persona->nuncaHaIngresado())->toBeFalse()
        ->and($persona->updated_at->equalTo($modificada))->toBeTrue();
});

test('nadie cambia sus propios roles ni carreras', function () {
    $this->actingAs($this->director)
        ->get(route('staff.members.index'))
        ->assertSee('Tu cuenta: tus roles y carreras los cambia otra persona.')
        ->assertDontSee(route('staff.members.edit', $this->director));

    $this->actingAs($this->director)->get(route('staff.members.edit', $this->director))->assertForbidden();
    editarFuncionario($this->director, $this->director, ['roles' => [idRol(Rol::COORDINADOR)]])->assertForbidden();

    $this->actingAs($this->admin)->get(route('staff.members.edit', $this->admin))->assertForbidden();

    expect(rolesDe($this->director))->toBe([Rol::DIRECTOR]);
});

test('lo que está fuera de su alcance no existe para él', function () {
    $deLogistica = coordinadorDe('Técnico en Logística');
    $desactivada = coordinadorDe('Ingeniería en Informática');
    $desactivada->update(['activo' => false]);
    $estudiante = crearEstudiante()->usuario;

    foreach ([$deLogistica, $desactivada, $this->admin, $estudiante] as $persona) {
        $this->actingAs($this->director)->get(route('staff.members.edit', $persona))->assertNotFound();
    }

    // Un estudiante no es funcionario ni para el administrador.
    $this->actingAs($this->admin)->get(route('staff.members.edit', $estudiante))->assertNotFound();
});

test('el administrador desactiva y reactiva cuentas, sin perder roles ni carreras', function () {
    $persona = coordinadorDe('Ingeniería en Informática');

    $this->actingAs($this->admin)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('Desactivar cuenta');

    $this->actingAs($this->admin)
        ->from(route('staff.members.edit', $persona))
        ->patch(route('admin.accounts.deactivate', $persona))
        ->assertRedirect(route('staff.members.edit', $persona))
        ->assertSessionHas('cuenta_resultado');

    $persona->refresh();

    expect($persona->activo)->toBeFalse()
        ->and(rolesDe($persona))->toBe([Rol::COORDINADOR])
        ->and(carrerasDe($persona))->toBe(['Ingeniería en Informática'])
        ->and(BitacoraAuditoria::where('accion', 'desactivar_cuenta')->sole()->registro_id)->toBe($persona->id);

    // Ya no puede entrar: se le cierra la sesión.
    $this->actingAs($persona)->get(route('staff.dashboard'))->assertRedirect(route('login'));

    $this->actingAs($this->admin)
        ->get(route('staff.members.edit', $persona))
        ->assertSee('Reactivar cuenta');

    $this->actingAs($this->admin)
        ->from(route('staff.members.edit', $persona))
        ->patch(route('admin.accounts.reactivate', $persona))
        ->assertSessionHas('cuenta_resultado', "Se reactivó la cuenta de {$persona->nombre_completo}: ya puede ingresar de nuevo.");

    expect($persona->fresh()->activo)->toBeTrue()
        ->and(BitacoraAuditoria::where('accion', 'reactivar_cuenta')->count())->toBe(1);
});

test('solo el administrador desactiva, y no su propia cuenta', function () {
    $persona = coordinadorDe('Ingeniería en Informática');

    $this->actingAs($this->director)->get(route('staff.members.edit', $persona))->assertDontSee('Desactivar cuenta');
    $this->actingAs($this->director)->patch(route('admin.accounts.deactivate', $persona))->assertForbidden();

    $this->actingAs($this->admin)
        ->from(route('staff.dashboard'))
        ->patch(route('admin.accounts.deactivate', $this->admin))
        ->assertSessionHasErrors(['cuenta' => 'No puedes desactivar tu propia cuenta.']);

    expect($persona->fresh()->activo)->toBeTrue()
        ->and($this->admin->fresh()->activo)->toBeTrue();
});

test('siempre queda al menos un administrador activo', function () {
    $mensaje = "No se puede: {$this->admin->nombre_completo} es el único administrador activo y siempre debe quedar al menos uno. "
        .'Primero dale el rol de administrador a otra persona.';

    expect(fn () => AlcanceFuncionarios::exigirOtroAdministradorActivo($this->admin, 'cuenta'))
        ->toThrow(ValidationException::class, $mensaje);

    // Un administrador desactivado no cuenta.
    $otra = usuarioConRol(Rol::ADMINISTRADOR);
    $otra->update(['activo' => false]);

    expect(fn () => AlcanceFuncionarios::exigirOtroAdministradorActivo($this->admin, 'cuenta'))
        ->toThrow(ValidationException::class);

    $otra->update(['activo' => true]);

    AlcanceFuncionarios::exigirOtroAdministradorActivo($this->admin, 'cuenta');

    // Con otra activa, se le puede quitar el rol o desactivar a cualquiera de las dos.
    editarFuncionario($this->admin, $otra, ['roles' => [idRol(Rol::DIRECTOR)], 'carreras' => [idCarrera('Técnico en Logística')]])
        ->assertSessionHasNoErrors();

    expect($otra->fresh()->esAdministrador())->toBeFalse();
});

test('una cuenta sin apellidos, como las de demostración, se edita sin exigirlos', function () {
    $persona = coordinadorDe('Ingeniería en Informática');
    $persona->update(['nombre' => 'Coordinación de Prueba', 'apellido_paterno' => null, 'apellido_materno' => null]);

    editarFuncionario($this->admin, $persona, [
        'nombre' => 'Coordinación de Prueba',
        'apellido_paterno' => '',
        'apellido_materno' => '',
        'roles' => [idRol(Rol::COORDINADOR), idRol(Rol::DIRECTOR)],
        'carreras' => [idCarrera('Ingeniería en Informática')],
    ])->assertSessionHasNoErrors();

    expect(rolesDe($persona))->toBe([Rol::COORDINADOR, Rol::DIRECTOR])
        ->and($persona->fresh()->apellido_paterno)->toBeNull();

    // Pero a quien ya tiene apellido no se le puede borrar.
    $conApellido = coordinadorDe('Ingeniería en Informática');

    editarFuncionario($this->admin, $conApellido, [
        'nombre' => $conApellido->nombre,
        'apellido_paterno' => '',
        'roles' => [idRol(Rol::COORDINADOR)],
        'carreras' => [idCarrera('Ingeniería en Informática')],
    ])->assertSessionHasErrors(['apellido_paterno' => 'Completa el campo apellido paterno.']);
});
