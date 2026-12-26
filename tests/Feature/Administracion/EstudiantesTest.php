<?php

use App\Models\BitacoraAuditoria;
use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estado;
use App\Models\Estudiante;
use App\Models\Modalidad;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Rules\RutChileno;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

/*
| Pantalla "Estudiantes": casilla estudiantes.editar (de inicio, Dirección y
| Coordinación) y el administrador. Corrige los datos del perfil del estudiante y lo
| cambia de carrera; sus solicitudes se van con él.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    Notification::fake();

    $this->admin = usuarioConRol(Rol::ADMINISTRADOR);
    $this->coordinadora = coordinadorDe('Ingeniería en Informática', 'Técnico en Programación y Análisis de Sistemas');
    $this->estudiante = crearEstudiante('Ingeniería en Informática');
});

function idDeCarrera(string $nombre): int
{
    return Carrera::where('nombre', $nombre)->value('id');
}

/** Los datos del formulario tal como están, con los cambios indicados. */
function datosDelEstudiante(Estudiante $estudiante, array $cambios = []): array
{
    return [
        'rut' => $estudiante->rut,
        'carrera_id' => $estudiante->carrera_id,
        'anio_ingreso' => $estudiante->anio_ingreso,
        'telefono' => $estudiante->telefono,
        'direccion' => $estudiante->direccion,
        'comuna_id' => $estudiante->comuna_id,
        ...$cambios,
    ];
}

function corregirEstudiante(Usuario $quien, Estudiante $estudiante, array $cambios = []): TestResponse
{
    return test()->actingAs($quien)
        ->from(route('staff.students.edit', $estudiante->usuario))
        ->put(route('staff.students.update', $estudiante->usuario), datosDelEstudiante($estudiante, $cambios));
}

test('entra quien tiene la casilla: de inicio, dirección, coordinación y administración', function () {
    $this->actingAs($this->coordinadora)->get(route('staff.students.index'))->assertOk();
    $this->actingAs(funcionarioDe(Rol::DIRECTOR, 'Ingeniería en Informática'))->get(route('staff.students.index'))->assertOk();
    $this->actingAs($this->admin)->get(route('staff.students.index'))->assertOk();
    $this->actingAs($this->estudiante->usuario)->get(route('staff.students.index'))->assertForbidden();

    // Menú y tarjeta del panel, solo con la casilla.
    $this->actingAs($this->coordinadora)->get(route('staff.dashboard'))
        ->assertSee(route('staff.students.index'))
        ->assertSee('› Estudiantes', false);

    // Desmarcar la casilla le quita el acceso, sin tocar el código.
    Rol::where('nombre', Rol::COORDINADOR)->firstOrFail()->permisos()
        ->detach(Permiso::where('nombre', Permiso::ESTUDIANTES_EDITAR)->value('id'));

    $coordinadora = $this->coordinadora->fresh();
    $this->actingAs($coordinadora)->get(route('staff.students.index'))->assertForbidden();
    $this->actingAs($coordinadora)->put(route('staff.students.update', $this->estudiante->usuario), datosDelEstudiante($this->estudiante))->assertForbidden();
    $this->actingAs($coordinadora)->get(route('staff.dashboard'))->assertDontSee(route('staff.students.index'));
});

test('sin sesión, lleva al inicio de sesión', function () {
    $this->get(route('staff.students.index'))->assertRedirect(route('login'));
});

test('quien tiene la casilla ve a los estudiantes activos de sus carreras', function () {
    $deProgramacion = crearEstudiante('Técnico en Programación y Análisis de Sistemas');
    $deLogistica = crearEstudiante('Técnico en Logística');
    $desactivado = crearEstudiante('Ingeniería en Informática');
    $desactivado->usuario->update(['activo' => false]);
    $sinPerfil = usuarioConRol(Rol::ESTUDIANTE);

    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.index'))
        ->assertOk()
        ->assertSee($this->estudiante->usuario->email)
        ->assertSee($this->estudiante->rut)
        ->assertSee($deProgramacion->usuario->email)
        ->assertDontSee($deLogistica->usuario->email)
        ->assertDontSee($desactivado->usuario->email)
        ->assertDontSee($sinPerfil->email)
        ->assertDontSee($this->coordinadora->email)
        ->assertSee('Estudiantes (2)')
        ->assertSee('pídele a Administración o a la dirección de esa carrera que lo cambie');

    $this->actingAs($this->coordinadora)->get(route('staff.students.edit', $deLogistica->usuario))->assertNotFound();
    $this->actingAs($this->coordinadora)->get(route('staff.students.edit', $desactivado->usuario))->assertNotFound();
    $this->actingAs($this->coordinadora)->get(route('staff.students.edit', $this->coordinadora))->assertNotFound();
    corregirEstudiante($this->coordinadora, $deLogistica, ['telefono' => '+56 9 1111 2222'])->assertNotFound();
});

test('el administrador ve a todos, también sin perfil y desactivados', function () {
    $deLogistica = crearEstudiante('Técnico en Logística');
    $desactivado = crearEstudiante('Ingeniería en Informática');
    $desactivado->usuario->update(['activo' => false]);
    $sinPerfil = usuarioConRol(Rol::ESTUDIANTE);

    $this->actingAs($this->admin)
        ->get(route('staff.students.index'))
        ->assertSee($deLogistica->usuario->email)
        ->assertSee($sinPerfil->email)
        ->assertSee('Aún no completa su perfil')
        ->assertDontSee($desactivado->usuario->email)
        ->assertDontSee($this->coordinadora->email);

    $this->actingAs($this->admin)
        ->get(route('staff.students.index', ['estado' => 'desactivados']))
        ->assertSee($desactivado->usuario->email)
        ->assertDontSee($deLogistica->usuario->email);

    // Sin perfil no hay datos que corregir, pero sí la cuenta.
    $this->actingAs($this->admin)
        ->get(route('staff.students.edit', $sinPerfil))
        ->assertOk()
        ->assertSee('Aún no completa su perfil: no hay RUT, carrera ni datos de contacto que corregir.')
        ->assertSee('Desactivar cuenta')
        ->assertDontSee('name="rut"', false);

    $this->actingAs($this->admin)
        ->put(route('staff.students.update', $sinPerfil), ['rut' => '11.111.111-1'])
        ->assertNotFound();
});

test('la búsqueda encuentra por nombre, correo o RUT, y filtra por carrera', function () {
    $this->estudiante->usuario->update(['nombre' => 'Valentina', 'apellido_paterno' => 'Fuentes']);
    $this->estudiante->update(['rut' => '12345678-5']);
    $otro = crearEstudiante('Técnico en Programación y Análisis de Sistemas');
    $otro->usuario->update(['nombre' => 'Tomás', 'apellido_paterno' => 'Rojas']);

    foreach (['valentina fuentes', '12.345.678-5', '12345678', $this->estudiante->usuario->email] as $busqueda) {
        $this->actingAs($this->coordinadora)
            ->get(route('staff.students.index', ['buscar' => $busqueda]))
            ->assertSee('Valentina Fuentes')
            ->assertDontSee('Tomás Rojas');
    }

    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.index', ['carrera' => idDeCarrera('Técnico en Programación y Análisis de Sistemas')]))
        ->assertSee('Tomás Rojas')
        ->assertDontSee('Valentina Fuentes');

    // Una carrera que no es suya no filtra: se ignora.
    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.index', ['carrera' => idDeCarrera('Técnico en Logística')]))
        ->assertSee('Tomás Rojas')
        ->assertSee('Valentina Fuentes');
});

test('un correo con números no se busca como RUT', function () {
    $this->estudiante->usuario->update(['nombre' => 'Valentina', 'apellido_paterno' => 'Fuentes', 'email' => 'vfuentes12@estudiante.ipss.cl']);
    $this->estudiante->update(['rut' => '12345678-5']);
    $otro = crearEstudiante('Técnico en Programación y Análisis de Sistemas');
    $otro->update(['rut' => '11122233-'.RutChileno::digitoVerificador('11122233')]);
    $otro->usuario->update(['nombre' => 'Tomás', 'apellido_paterno' => 'Rojas']);

    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.index', ['buscar' => 'vfuentes12@estudiante.ipss.cl']))
        ->assertSee('Valentina Fuentes')
        ->assertDontSee('Tomás Rojas');

    // Un RUT incompleto sí se busca como RUT.
    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.index', ['buscar' => '11.122']))
        ->assertSee('Tomás Rojas')
        ->assertDontSee('Valentina Fuentes');
});

test('corrige los datos del estudiante y lo anota en la bitácora', function () {
    $this->estudiante->update(['rut' => '12345678-5', 'telefono' => '+56911112222', 'anio_ingreso' => 2022]);
    $comuna = Comuna::factory()->create(['nombre' => 'Ñuñoa']);
    $direccionAntes = $this->estudiante->direccion.', '.$this->estudiante->comuna->nombre;

    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.edit', $this->estudiante->usuario))
        ->assertOk()
        ->assertSee('name="rut"', false)
        ->assertSee('La carrera decide quién ve sus solicitudes.')
        ->assertDontSee('Desactivar cuenta');

    corregirEstudiante($this->coordinadora, $this->estudiante, [
        'rut' => '11.111.111-1',
        'anio_ingreso' => 2023,
        'telefono' => '+56 9 3333 4444',
        'direccion' => 'Av. Grecia 123',
        'comuna_id' => $comuna->id,
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSessionHas('estudiantes_resultado.detalle', [
            'RUT: antes «12345678-5», ahora «11111111-1».',
            'Año de ingreso: antes «2022», ahora «2023».',
            'Teléfono: antes «+56911112222», ahora «+56 9 3333 4444».',
            "Domicilio: antes «{$direccionAntes}», ahora «Av. Grecia 123, Ñuñoa».",
        ]);

    expect($this->estudiante->fresh())
        ->rut->toBe('11111111-1')
        ->anio_ingreso->toBe(2023)
        ->telefono->toBe('+56 9 3333 4444')
        ->direccion->toBe('Av. Grecia 123')
        ->comuna_id->toBe($comuna->id);

    $registro = BitacoraAuditoria::where('accion', 'editar_estudiante')->sole();

    expect($registro->usuario_id)->toBe($this->coordinadora->id)
        ->and($registro->detalle)->toBe([
            'correo' => $this->estudiante->usuario->email,
            'rut' => ['antes' => '12345678-5', 'despues' => '11111111-1'],
            'anio_ingreso' => ['antes' => '2022', 'despues' => '2023'],
            'telefono' => ['antes' => '+56911112222', 'despues' => '+56 9 3333 4444'],
            'domicilio' => ['antes' => $direccionAntes, 'despues' => 'Av. Grecia 123, Ñuñoa'],
        ]);

    // Sin cambios, lo avisa y no escribe en la bitácora.
    corregirEstudiante($this->coordinadora, $this->estudiante->fresh())
        ->assertSessionHas('estudiantes_resultado', ['titulo' => 'No había cambios que guardar.', 'detalle' => []]);

    expect(BitacoraAuditoria::where('accion', 'editar_estudiante')->count())->toBe(1);
});

test('valida el RUT, que no se repita, y el teléfono', function () {
    $otro = crearEstudiante();

    corregirEstudiante($this->coordinadora, $this->estudiante, ['rut' => '12.345.678-9'])
        ->assertSessionHasErrors(['rut' => 'El RUT no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.']);

    corregirEstudiante($this->coordinadora, $this->estudiante, ['rut' => $otro->rut])
        ->assertSessionHasErrors(['rut' => 'Este RUT ya está registrado por otro estudiante.']);

    corregirEstudiante($this->coordinadora, $this->estudiante, ['telefono' => 'llámame'])
        ->assertSessionHasErrors(['telefono' => 'Ingresa solo números (puedes anteponer +56), entre 8 y 19 dígitos.']);

    corregirEstudiante($this->coordinadora, $this->estudiante, ['carrera_id' => 99999])
        ->assertSessionHasErrors(['carrera_id' => 'Selecciona una carrera de la lista.']);

    // Su propio RUT, escrito con puntos, no cuenta como repetido.
    $cuerpo = substr($this->estudiante->rut, 0, -2);
    corregirEstudiante($this->coordinadora, $this->estudiante, ['rut' => number_format((int) $cuerpo, 0, '', '.').substr($this->estudiante->rut, -2)])
        ->assertSessionHasNoErrors();
});

test('cambiar de carrera se confirma, y sus solicitudes en curso se van con él', function () {
    $solicitud = crearSolicitud($this->estudiante, Modalidad::CLINICA, Estado::EN_REVISION);
    $deProgramacion = coordinadorDe('Técnico en Programación y Análisis de Sistemas');
    $deInformatica = coordinadorDe('Ingeniería en Informática');

    // La ventana muestra cuántas solicitudes se van.
    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSee('Su solicitud pasa a la nueva carrera, aunque esté en curso')
        ->assertSee('Sí, cambiar de carrera');

    // Sin confirmar, no se cambia.
    corregirEstudiante($this->coordinadora, $this->estudiante, ['carrera_id' => idDeCarrera('Técnico en Programación y Análisis de Sistemas')])
        ->assertSessionHasErrors(['carrera_id' => 'Cambiaste la carrera: confírmalo en la ventana que aparece al guardar.']);

    expect($this->estudiante->fresh()->carrera->nombre)->toBe('Ingeniería en Informática');

    corregirEstudiante($this->coordinadora, $this->estudiante, [
        'carrera_id' => idDeCarrera('Técnico en Programación y Análisis de Sistemas'),
        'confirmar_carrera' => '1',
    ])
        ->assertSessionHasNoErrors()
        // Sigue a su cargo: vuelve a la misma pantalla.
        ->assertRedirect(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSessionHas('estudiantes_resultado.detalle', [
            'Carrera: antes «Ingeniería en Informática», ahora «Técnico en Programación y Análisis de Sistemas».',
            'Sus solicitudes, también las que están en curso, ahora las ven los directores y coordinadores de «Técnico en Programación y Análisis de Sistemas».',
        ]);

    expect(BitacoraAuditoria::where('accion', 'editar_estudiante')->sole()->detalle['carrera'])
        ->toBe(['antes' => 'Ingeniería en Informática', 'despues' => 'Técnico en Programación y Análisis de Sistemas']);

    // La solicitud en revisión pasó a la nueva carrera.
    $this->actingAs($deProgramacion)->get(route('staff.practices.show', $solicitud))->assertOk();
    $this->actingAs($deInformatica)->get(route('staff.practices.show', $solicitud))->assertNotFound();
});

test('al pasarlo a una carrera que no tiene a cargo, deja de verlo', function () {
    $solicitud = crearSolicitud($this->estudiante);
    $deLogistica = coordinadorDe('Técnico en Logística');

    $this->actingAs($this->coordinadora)
        ->get(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSee('data-ajena="1"', false)
        ->assertSee('dejarás de ver a este estudiante y sus solicitudes');

    corregirEstudiante($this->coordinadora, $this->estudiante, [
        'carrera_id' => idDeCarrera('Técnico en Logística'),
        'confirmar_carrera' => '1',
    ])
        ->assertRedirect(route('staff.students.index'))
        ->assertSessionHas('estudiantes_resultado.detalle', [
            'Carrera: antes «Ingeniería en Informática», ahora «Técnico en Logística».',
            'Sus solicitudes, también las que están en curso, ahora las ven los directores y coordinadores de «Técnico en Logística».',
            'Esa carrera no está a tu cargo, así que deja de aparecer en tu lista.',
        ]);

    $this->actingAs($this->coordinadora)->get(route('staff.students.edit', $this->estudiante->usuario))->assertNotFound();
    $this->actingAs($this->coordinadora)->get(route('staff.practices.show', $solicitud))->assertNotFound();
    $this->actingAs($deLogistica)->get(route('staff.practices.show', $solicitud))->assertOk();
});

test('una carrera que ya no está activa se puede conservar, pero no elegir', function () {
    $antigua = Carrera::factory()->create(['nombre' => 'Carrera antigua', 'activa' => false]);
    $this->estudiante->update(['carrera_id' => $antigua->id]);

    $this->actingAs($this->admin)
        ->get(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSee('Carrera antigua (no activa)');

    corregirEstudiante($this->admin, $this->estudiante->fresh(), ['telefono' => '+56 9 5555 6666'])
        ->assertSessionHasNoErrors();

    $otro = crearEstudiante();

    corregirEstudiante($this->admin, $otro, ['carrera_id' => $antigua->id, 'confirmar_carrera' => '1'])
        ->assertSessionHasErrors(['carrera_id' => 'Selecciona una carrera de la lista.']);
});

test('el administrador desactiva y reactiva la cuenta de un estudiante; los demás no', function () {
    $this->actingAs($this->admin)
        ->get(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSee('Desactivar cuenta')
        ->assertSee('conserva sus datos y sus solicitudes');

    $this->actingAs($this->coordinadora)
        ->patch(route('admin.accounts.deactivate', $this->estudiante->usuario))
        ->assertForbidden();

    $this->actingAs($this->admin)
        ->from(route('staff.students.edit', $this->estudiante->usuario))
        ->patch(route('admin.accounts.deactivate', $this->estudiante->usuario))
        ->assertRedirect(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSessionHas('cuenta_resultado');

    expect($this->estudiante->usuario->fresh()->activo)->toBeFalse()
        ->and($this->estudiante->fresh())->not->toBeNull();

    $this->actingAs($this->admin)
        ->get(route('staff.students.edit', $this->estudiante->usuario))
        ->assertSee('Reactivar cuenta');

    $this->actingAs($this->admin)
        ->from(route('staff.students.edit', $this->estudiante->usuario))
        ->patch(route('admin.accounts.reactivate', $this->estudiante->usuario));

    expect($this->estudiante->usuario->fresh()->activo)->toBeTrue();
});

test('desde la solicitud, quien tiene la casilla llega a corregir los datos del estudiante', function () {
    $solicitud = crearSolicitud($this->estudiante);

    $this->actingAs($this->coordinadora)
        ->get(route('staff.practices.show', $solicitud))
        ->assertSee('Corregir datos o carrera →')
        ->assertSee(route('staff.students.edit', $this->estudiante->usuario));

    // Un rol que solo ve solicitudes no tiene el enlace.
    $lectura = Rol::create(['nombre' => 'lectura', 'descripcion' => 'Solo lectura']);
    $lectura->permisos()->attach(Permiso::where('nombre', Permiso::SOLICITUDES_VER)->value('id'));
    $soloVe = funcionarioDe('lectura', 'Ingeniería en Informática');

    $this->actingAs($soloVe)
        ->get(route('staff.practices.show', $solicitud))
        ->assertOk()
        ->assertDontSee('Corregir datos o carrera');

    // Ni el estudiante en su propia solicitud.
    $this->actingAs($this->estudiante->usuario)
        ->get(route('student.practices.show', $solicitud))
        ->assertOk()
        ->assertDontSee('Corregir datos o carrera');
});
