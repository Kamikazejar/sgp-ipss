<?php

use App\Models\Modalidad;

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    enInscripcionAbierta();

    $this->usuario = crearEstudiante()->usuario;
});

function consultarEmpresa(string $rut)
{
    return test()->actingAs(test()->usuario)
        ->getJson(route('student.practices.lookup.company', ['rut' => $rut]));
}

function consultarSupervisor(string $rutEmpresa, string $rut)
{
    return test()->actingAs(test()->usuario)
        ->getJson(route('student.practices.lookup.supervisor', ['empresa_rut' => $rutEmpresa, 'rut' => $rut]));
}

test('al escribir el RUT de una empresa registrada se carga su razón social', function () {
    empresaRegistrada();

    // Acepta el RUT con puntos y guion, como lo escribe el estudiante.
    consultarEmpresa('76.123.456-0')
        ->assertOk()
        ->assertExactJson([
            'encontrado' => true,
            'activo' => true,
            'campos' => [
                'empresa_razon_social' => 'Empresa Tecnológica SpA',
            ],
        ]);
});

test('una empresa no registrada responde que no se encontró', function () {
    consultarEmpresa('76.123.456-0')
        ->assertOk()
        ->assertExactJson(['encontrado' => false]);
});

test('una empresa inactiva se encuentra igual, marcada como inactiva', function () {
    empresaRegistrada(['activo' => false]);

    consultarEmpresa('76123456-0')
        ->assertOk()
        ->assertJson(['encontrado' => true, 'activo' => false]);
});

test('un RUT con dígito verificador incorrecto se rechaza', function () {
    consultarEmpresa('76.123.456-1')->assertUnprocessable()->assertJsonValidationErrors('rut');
    consultarSupervisor('76.123.456-0', '11.111.111-2')->assertUnprocessable()->assertJsonValidationErrors('rut');
    consultarSupervisor('76.123.456-1', '11.111.111-1')->assertUnprocessable()->assertJsonValidationErrors('empresa_rut');
});

test('al escribir el RUT de un supervisor registrado en la empresa se cargan sus datos', function () {
    supervisorRegistrado(empresaRegistrada());

    consultarSupervisor('76.123.456-0', '11.111.111-1')
        ->assertOk()
        ->assertExactJson([
            'encontrado' => true,
            'activo' => true,
            'campos' => [
                'supervisor_nombre' => 'Supervisora de Prueba',
                'supervisor_telefono' => '+56 9 0000 0001',
                'supervisor_email' => 'supervisora@empresa.cl',
            ],
        ]);
});

test('el supervisor solo se encuentra dentro de la empresa indicada', function () {
    supervisorRegistrado(empresaRegistrada());
    empresaRegistrada(['rut_empresa' => '77777777-7', 'razon_social' => 'Otra Empresa SpA']);

    // Misma persona, otra empresa: no se entregan sus datos.
    consultarSupervisor('77.777.777-7', '11.111.111-1')->assertOk()->assertExactJson(['encontrado' => false]);

    // Empresa sin registrar.
    consultarSupervisor('22.222.222-2', '11.111.111-1')->assertOk()->assertExactJson(['encontrado' => false]);

    consultarSupervisor('76.123.456-0', '11.111.111-1')->assertOk()->assertJson(['encontrado' => true]);
});

test('solo los estudiantes con perfil completo pueden consultar', function () {
    empresaRegistrada();
    $url = route('student.practices.lookup.company', ['rut' => '76.123.456-0']);

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(usuarioConRol('coordinador'))->getJson($url)->assertForbidden();
});

test('las consultas de empresa y supervisor suman un límite de 30 por minuto', function () {
    for ($i = 0; $i < 15; $i++) {
        consultarEmpresa('76.123.456-0')->assertOk();
        consultarSupervisor('76.123.456-0', '11.111.111-1')->assertOk();
    }

    consultarEmpresa('76.123.456-0')->assertTooManyRequests();
    consultarSupervisor('76.123.456-0', '11.111.111-1')->assertTooManyRequests();

    // Al minuto se libera.
    $this->travel(61)->seconds();

    consultarEmpresa('76.123.456-0')->assertOk();
});

test('el formulario pide el RUT primero y busca apenas se termina de escribir', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertOk()
        ->assertSeeInOrder([
            'name="empresa_rut"', 'name="empresa_razon_social"',
            'name="supervisor_rut"', 'name="supervisor_nombre"', 'name="supervisor_telefono"', 'name="supervisor_email"',
        ], false)
        ->assertDontSee('name="empresa_giro"', false)
        ->assertDontSee('name="empresa_comuna_id"', false)
        ->assertDontSee('name="supervisor_cargo"', false)
        ->assertDontSee('name="supervisor_celular"', false)
        ->assertSee('x-on:input.debounce.400ms="buscarEmpresa()"', false)
        ->assertSee('x-on:input.debounce.400ms="buscarSupervisor()"', false)
        ->assertSee('El RUT de la empresa no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.', false)
        ->assertSee(str_replace('/', '\/', route('student.practices.lookup.company')), false);
});

test('la sección del supervisor espera a que la empresa tenga RUT y razón social', function () {
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::CONVENCIONAL]))
        ->assertOk()
        ->assertSee('x-init="revisarEmpresa()"', false)
        ->assertSeeInOrder([
            'Primero completa el RUT y la razón social de la empresa. Después podrás ingresar',
            'a tu supervisor',
            'x-show="empresaLista"',
            'name="supervisor_rut"',
        ], false)
        // Mientras está oculta, los campos van deshabilitados: no bloquean el envío.
        ->assertSee(':disabled="! empresaLista"', false);

    // En experiencia profesional es la jefatura directa.
    $this->actingAs($this->usuario)
        ->get(route('student.practices.create', ['modalidad' => Modalidad::EXPERIENCIA]))
        ->assertSee('a tu jefatura directa');
});
