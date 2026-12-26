<?php

use App\Support\TextoEnriquecido;

test('conserva el formato permitido y los acentos', function () {
    expect(TextoEnriquecido::limpiar('<p>Corrige la <b>ficha</b> y la <i>acción</i> del <u>señor</u> <strike>Núñez</strike>.</p>'))
        ->toBe('<p>Corrige la <strong>ficha</strong> y la <em>acción</em> del <u>señor</u> <s>Núñez</s>.</p>');

    expect(TextoEnriquecido::limpiar('<ul><li>uno</li></ul><ol><li>dos</li></ol><div>tres<br>cuatro</div>'))
        ->toBe('<ul><li>uno</li></ul><ol><li>dos</li></ol><div>tres<br>cuatro</div>');
});

test('convierte el color y el tamaño del editor en valores controlados', function () {
    expect(TextoEnriquecido::limpiar('<font color="#B91C1C" size="5">rojo grande</font>'))
        ->toBe('<span class="sgp-texto-grande" style="color: #b91c1c">rojo grande</span>');

    expect(TextoEnriquecido::limpiar('<span style="color: rgb(29, 78, 216); font-size: x-small; font-weight: bold">azul</span>'))
        ->toBe('<strong><span class="sgp-texto-chico" style="color: #1d4ed8">azul</span></strong>');

    // Un color raro o un estilo peligroso se descarta; el texto queda.
    expect(TextoEnriquecido::limpiar('<span style="color: expression(alert(1)); background: url(x)">a</span><font color="red">b</font>'))
        ->toBe('ab');
});

test('cada color y tamaño del editor queda en uno de los valores controlados', function (string $html, string $esperado) {
    expect(TextoEnriquecido::limpiar($html))->toBe($esperado);
})->with([
    'color de tres cifras' => ['<span style="color: #F0A">a</span>', '<span style="color: #ff00aa">a</span>'],
    'color rgb fuera de rango' => ['<span style="color: rgb(300, 0, 0)">a</span>', 'a'],
    'letra 2: chica' => ['<font size="2">a</font>', '<span class="sgp-texto-chico">a</span>'],
    'letra 3: la normal' => ['<font size="3">a</font>', 'a'],
    'letra 7: muy grande' => ['<font size="7">a</font>', '<span class="sgp-texto-muy-grande">a</span>'],
    'CSS large: grande' => ['<span style="font-size: large">a</span>', '<span class="sgp-texto-grande">a</span>'],
    'CSS xx-large: muy grande' => ['<span style="font-size: xx-large">a</span>', '<span class="sgp-texto-muy-grande">a</span>'],
    'CSS de Safari: muy grande' => ['<span style="font-size: -webkit-xxx-large">a</span>', '<span class="sgp-texto-muy-grande">a</span>'],
    'CSS en píxeles: se descarta' => ['<span style="font-size: 40px">a</span>', 'a'],
]);

test('elimina scripts, eventos, enlaces e imágenes', function (string $html, string $esperado) {
    expect(TextoEnriquecido::limpiar($html))->toBe($esperado);
})->with([
    'script' => ['<p>hola</p><script>alert(1)</script>', '<p>hola</p>'],
    'evento en párrafo' => ['<p onclick="alert(1)" style="x">hola</p>', '<p>hola</p>'],
    'imagen' => ['<img src=x onerror=alert(1)>texto', 'texto'],
    'enlace javascript' => ['<a href="javascript:alert(1)">clic</a>', 'clic'],
    'iframe y svg' => ['<iframe src="x"></iframe><svg><script>alert(1)</script></svg>ok', 'ok'],
    'texto que parece HTML' => ['&lt;script&gt;alert(1)&lt;/script&gt;', '&lt;script&gt;alert(1)&lt;/script&gt;'],
    'atributo roto' => ['"><img src=x onerror=alert(1)>', '"&gt;'],
    'comentario' => ['a<!-- <script>alert(1)</script> -->b', 'ab'],
]);

test('sin texto visible queda vacío', function (?string $html) {
    expect(TextoEnriquecido::limpiar($html))->toBe('');
})->with([null, '', '   ', '<p><br></p>', '<p>&nbsp;</p><div> </div>', '<script>texto</script>']);

test('un anidamiento exagerado no rompe el saneado', function () {
    // Más allá de 40 niveles solo se copia el texto.
    $html = str_repeat('<b>', 200).'fondo'.str_repeat('</b>', 200);
    expect(TextoEnriquecido::limpiar($html))->toBe(str_repeat('<strong>', 40).'fondo'.str_repeat('</strong>', 40));

    // Más allá de 256, el lector de HTML de PHP descarta el contenido: queda vacío y se rechaza.
    $html = str_repeat('<span>', 500).'fondo'.str_repeat('</span>', 500);
    expect(TextoEnriquecido::limpiar($html))->toBe('');
});
