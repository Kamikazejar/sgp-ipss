<?php

use App\Rules\RutChileno;

/*
| Regla del RUT chileno (app/Rules/RutChileno): formato, dígito verificador (módulo 11) y
| cómo se guarda y se escribe. No necesita Laravel: se llama a la regla directamente.
*/

/** Los mensajes con que la regla rechaza el valor (vacío: lo acepta). */
function erroresDeRut(mixed $valor): array
{
    $errores = [];

    (new RutChileno)->validate('RUT', $valor, function (string $mensaje) use (&$errores) {
        $errores[] = $mensaje;
    });

    return $errores;
}

test('calcula el dígito verificador, también cuando es K o 0', function (string $cuerpo, string $digito) {
    expect(RutChileno::digitoVerificador($cuerpo))->toBe($digito);
})->with([
    'ocho dígitos' => ['12345678', '5'],
    'siete dígitos' => ['7654321', '6'],
    'K' => ['97000050', 'K'],
    'K con ocho dígitos' => ['10000013', 'K'],
    'cero' => ['76123456', '0'],
    'cero con siete dígitos' => ['1000013', '0'],
]);

test('normaliza el RUT como se guarda: sin puntos, con guion y K mayúscula', function (string $escrito, string $guardado) {
    expect(RutChileno::normalizar($escrito))->toBe($guardado);
})->with([
    'con puntos y k minúscula' => ['97.000.050-k', '97000050-K'],
    'sin guion' => ['123456785', '12345678-5'],
    'con espacios' => [' 12 345 678 - 5 ', '12345678-5'],
    'ya normalizado' => ['7654321-6', '7654321-6'],
    'un solo carácter' => ['5', '5'],
    'vacío' => ['', ''],
]);

test('escribe el RUT con puntos, como en una carta', function (string $rut, string $conPuntos) {
    expect(RutChileno::conPuntos($rut))->toBe($conPuntos);
})->with([
    'ocho dígitos' => ['12345678-5', '12.345.678-5'],
    'siete dígitos' => ['7654321-6', '7.654.321-6'],
    'con K' => ['97000050-k', '97.000.050-K'],
    'sin guion' => ['123456785', '12.345.678-5'],
]);

test('un texto que no es un RUT queda tal cual al escribirlo con puntos', function () {
    expect(RutChileno::conPuntos('sin rut'))->toBe('sin rut')
        ->and(RutChileno::conPuntos('K-1'))->toBe('K-1');
});

test('acepta un RUT normalizado con su dígito correcto', function (string $rut) {
    expect(erroresDeRut($rut))->toBe([]);
})->with(['12345678-5', '7654321-6', '97000050-K', '76123456-0', '11111111-1']);

test('rechaza un RUT que no tiene el formato normalizado', function (mixed $valor) {
    expect(erroresDeRut($valor))->toBe(['El :attribute no tiene un formato válido (ej. 12.345.678-5).']);
})->with([
    'con puntos' => '12.345.678-5',
    'sin guion' => '123456785',
    'k minúscula' => '97000050-k',
    'cuerpo muy corto' => '123456-0',
    'cuerpo muy largo' => '123456789-0',
    'letras' => 'abcdefgh-1',
    'vacío' => '',
    'no es texto' => 123456785,
    'nulo' => null,
]);

test('rechaza un RUT con el dígito equivocado, sin decir cuál es el correcto', function () {
    $errores = erroresDeRut('12345678-9');

    expect($errores)->toBe(['El :attribute no es válido: el dígito después del guion no corresponde. Revisa que esté bien escrito.'])
        ->and($errores[0])->not->toContain('5');
});
