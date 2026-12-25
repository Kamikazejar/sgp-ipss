<?php

use App\Models\Carrera;
use App\Models\Comuna;
use App\Models\Estudiante;
use App\Rules\RutChileno;
use App\Support\DatosEstudiante;
use Illuminate\Support\Facades\Validator;

/*
| Reglas, mensajes y lectura de los datos del estudiante (app/Support/DatosEstudiante; RF_02,
| RF_17): «Completar perfil», «Mi perfil» y la pantalla «Estudiantes» validan igual.
*/

beforeEach(function () {
    sembrarCatalogosDeSolicitudes();
    $this->travelTo(now()->setDate(2026, 10, 15)->setTime(10, 0));
    $this->comuna = Comuna::factory()->create(['nombre' => 'Ñuñoa']);
});

function perfilDeEstudiante(array $cambios = []): array
{
    return [
        'rut' => '20000001-'.RutChileno::digitoVerificador('20000001'),
        'carrera_id' => Carrera::where('nombre', 'Ingeniería en Informática')->value('id'),
        'telefono' => '+56 9 1234 5678',
        'direccion' => 'Av. Grecia 1234',
        'comuna_id' => Comuna::where('nombre', 'Ñuñoa')->value('id'),
        'anio_ingreso' => 2024,
        'trabaja_en_area' => false,
        ...$cambios,
    ];
}

/** @return array<string, list<string>> */
function erroresDelPerfil(array $datos, ?Estudiante $actual = null): array
{
    return Validator::make($datos, DatosEstudiante::reglas($actual), DatosEstudiante::mensajes(), DatosEstudiante::atributos())
        ->errors()->toArray();
}

test('acepta un perfil completo', function () {
    expect(erroresDelPerfil(perfilDeEstudiante()))->toBe([]);
});

test('rechaza el dato que no sirve, con un mensaje en español', function (string $campo, mixed $valor, string $mensaje) {
    $errores = erroresDelPerfil(perfilDeEstudiante([$campo => $valor]));

    // La pantalla muestra el primer mensaje de cada campo.
    expect(array_keys($errores))->toBe([$campo])
        ->and($errores[$campo][0])->toBe($mensaje);
})->with([
    'sin dirección' => ['direccion', '', 'Debes completar el campo dirección.'],
    'sin comuna' => ['comuna_id', null, 'Debes completar el campo comuna.'],
    'una comuna que no existe' => ['comuna_id', 999999, 'Selecciona una comuna de la lista.'],
    'una carrera que no existe' => ['carrera_id', 999999, 'Selecciona una carrera de la lista.'],
    'un teléfono con letras' => ['telefono', '9 1234 abcd', 'Ingresa solo números (puedes anteponer +56), entre 8 y 19 dígitos.'],
    'un teléfono corto' => ['telefono', '1234567', 'Ingresa solo números (puedes anteponer +56), entre 8 y 19 dígitos.'],
    'un año que no es número' => ['anio_ingreso', 'dos mil', 'El año de ingreso debe ser un número.'],
    'un año anterior a 1990' => ['anio_ingreso', 1989, 'El año de ingreso no puede ser anterior a 1990.'],
    'un año futuro' => ['anio_ingreso', 2027, 'El año de ingreso no puede ser posterior a 2026.'],
    'un RUT sin guion' => ['rut', '200000011', 'El RUT no tiene un formato válido (ej. 12.345.678-5).'],
]);

test('el RUT no puede ser el de otro estudiante, pero al editar su propio RUT no cuenta como repetido', function () {
    $otro = crearEstudiante();

    expect(erroresDelPerfil(perfilDeEstudiante(['rut' => $otro->rut])))->toBe(['rut' => ['Este RUT ya está registrado por otro estudiante.']])
        ->and(erroresDelPerfil(perfilDeEstudiante(['rut' => $otro->rut]), $otro))->toBe([]);
});

test('una carrera cerrada no se elige, salvo la que el estudiante ya tiene', function () {
    $estudiante = crearEstudiante('Técnico en Logística');
    $logistica = $estudiante->carrera_id;
    Carrera::whereKey($logistica)->update(['activa' => false]);
    $otro = crearEstudiante();
    $cerrada = ['carrera_id' => ['Selecciona una carrera de la lista.']];

    expect(erroresDelPerfil(perfilDeEstudiante(['carrera_id' => $logistica])))->toBe($cerrada)
        ->and(erroresDelPerfil(perfilDeEstudiante(['rut' => $estudiante->rut, 'carrera_id' => $logistica]), $estudiante))->toBe([])
        // Vale solo para la carrera del estudiante que se edita, no para la de otro.
        ->and(erroresDelPerfil(perfilDeEstudiante(['rut' => $otro->rut, 'carrera_id' => $logistica]), $otro))->toBe($cerrada);
});

test('lee los datos como se muestran y describe qué cambió', function () {
    $estudiante = crearEstudiante();
    $estudiante->update(['anio_ingreso' => 2023, 'telefono' => '+56911112222', 'direccion' => 'Av. Grecia 1234', 'comuna_id' => $this->comuna->id]);

    $antes = DatosEstudiante::legibles($estudiante->fresh());

    $estudiante->update(['telefono' => '+56933334444', 'carrera_id' => Carrera::where('nombre', 'Técnico en Logística')->value('id')]);
    $despues = DatosEstudiante::legibles($estudiante->fresh());
    $cambios = DatosEstudiante::cambios($antes, $despues);

    expect($antes)->toBe([
        'rut' => $estudiante->rut,
        'carrera' => 'Ingeniería en Informática',
        'anio_ingreso' => '2023',
        'telefono' => '+56911112222',
        'domicilio' => 'Av. Grecia 1234, Ñuñoa',
    ])
        ->and($cambios)->toBe([
            'carrera' => ['antes' => 'Ingeniería en Informática', 'despues' => 'Técnico en Logística'],
            'telefono' => ['antes' => '+56911112222', 'despues' => '+56933334444'],
        ])
        ->and(DatosEstudiante::describir($cambios))->toBe([
            'Carrera: antes «Ingeniería en Informática», ahora «Técnico en Logística».',
            'Teléfono: antes «+56911112222», ahora «+56933334444».',
        ])
        ->and(DatosEstudiante::cambios($despues, $despues))->toBe([]);
});

test('sin domicilio completo, el domicilio queda vacío; y un dato nuevo cuenta como cambio desde vacío', function () {
    $estudiante = crearEstudiante();
    $estudiante->update(['direccion' => null]);

    expect(DatosEstudiante::legibles($estudiante->fresh())['domicilio'])->toBe('')
        ->and(DatosEstudiante::cambios([], ['domicilio' => 'Av. Grecia 1234, Ñuñoa']))->toBe(['domicilio' => ['antes' => '', 'despues' => 'Av. Grecia 1234, Ñuñoa']])
        ->and(DatosEstudiante::describir(['rut' => ['antes' => '', 'despues' => '20000001-9'], 'anio_ingreso' => ['antes' => '2023', 'despues' => '2024']]))
        ->toBe(['RUT: antes «», ahora «20000001-9».', 'Año de ingreso: antes «2023», ahora «2024».']);
});
