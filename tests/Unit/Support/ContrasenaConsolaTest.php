<?php

use App\Support\ContrasenaConsola;
use Illuminate\Console\Command;

/*
| Contraseña pedida en la consola dos veces, sin mostrarla (app/Support/ContrasenaConsola; la
| usan DemoUserSeeder y sgp:admin). La consola se simula: no se escribe nada a mano.
*/

/** Una consola en la que se escribe esa contraseña y después esa confirmación. */
function consolaQueResponde(string $contrasena, string $confirmacion, string $pregunta = 'Contraseña (mínimo 8 caracteres)'): Command
{
    $comando = Mockery::mock(Command::class);
    $comando->shouldReceive('secret')->once()->with($pregunta)->andReturn($contrasena);
    $comando->shouldReceive('secret')->once()->with('Repite la contraseña')->andReturn($confirmacion);

    return $comando;
}

test('devuelve la contraseña si se escribió igual las dos veces', function () {
    $comando = consolaQueResponde('clave-segura-1', 'clave-segura-1');
    $comando->shouldNotReceive('error');

    expect(ContrasenaConsola::pedir($comando))->toBe('clave-segura-1');
});

test('se le puede cambiar la pregunta', function () {
    $comando = consolaQueResponde('clave-segura-1', 'clave-segura-1', 'Contraseña del administrador');

    expect(ContrasenaConsola::pedir($comando, 'Contraseña del administrador'))->toBe('clave-segura-1');
});

test('no acepta la contraseña que no sirve y dice por qué', function (string $contrasena, string $confirmacion, string $mensaje) {
    $comando = consolaQueResponde($contrasena, $confirmacion);
    $comando->shouldReceive('error')->once()->with($mensaje);

    expect(ContrasenaConsola::pedir($comando))->toBeNull();
})->with([
    'vacía' => ['', '', 'La contraseña es obligatoria.'],
    'distinta la segunda vez' => ['clave-segura-1', 'clave-segura-2', 'Las contraseñas no coinciden.'],
    'de menos de 8 caracteres' => ['corta', 'corta', 'La contraseña debe tener al menos 8 caracteres.'],
]);

test('deja igual el texto que ya está en UTF-8', function () {
    expect(ContrasenaConsola::aUtf8('contraseña ñandú'))->toBe('contraseña ñandú');
});

test('en Windows, pasa a UTF-8 la respuesta que llega en la página de códigos de la consola', function () {
    // La «ñ» es el byte A4 en las páginas de códigos 850 (Windows en español) y 437.
    expect(ContrasenaConsola::aUtf8("contrase\xA4a"))->toBe('contraseña');
})->skip(! function_exists('sapi_windows_cp_conv') || ! in_array(sapi_windows_cp_get('oem'), [437, 850], true), 'Solo en Windows con la página de códigos 850 o 437.');
