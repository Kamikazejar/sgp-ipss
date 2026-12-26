<?php

use App\Support\ListaTaller;

/*
| Lectura de la lista del Taller de Integración que sube Coordinación (app/Support/ListaTaller;
| HU-05): la planilla .csv como la guarda Excel, con los encabezados en cualquier orden.
*/

/** Cómo se ve cada encabezado obligatorio que falta, más la indicación de la plantilla. */
function faltaEnLaLista(string $faltan): string
{
    return $faltan.' La primera fila debe tener los encabezados: RUT; Nombres; Apellido paterno; Apellido materno; Correo; Título (descarga la plantilla).';
}

test('la plantilla vacía trae los encabezados, con BOM y punto y coma, para abrirla en Excel', function () {
    expect(ListaTaller::plantilla())->toBe("\u{FEFF}RUT;Nombres;Apellido paterno;Apellido materno;Correo;Título\r\n");
});

test('lee la plantilla llena: una fila por estudiante, sin las filas vacías y con su número de línea', function () {
    $filas = ListaTaller::leer(ListaTaller::plantilla()
        ."20.000.001-1;  JUAN   PABLO ;PÉREZ;soto;Juan.Perez@Estudiante.IPSS.cl;Intermedio\r\n"
        .";;;;;\r\n"
        ."12345678-5;María José;de la Fuente;;mj@estudiante.ipss.cl;FINAL\r\n"
        .";;;;;\r\n");

    expect($filas)->toBe([
        [
            'linea' => 2, 'rut' => '20.000.001-1', 'nombre' => 'Juan Pablo', 'apellido_paterno' => 'Pérez',
            // Un nombre todo en mayúsculas pasa a nombre propio; uno en minúsculas o mixto se respeta.
            'apellido_materno' => 'soto', 'email' => 'juan.perez@estudiante.ipss.cl', 'titulo' => 'intermedio',
        ],
        [
            'linea' => 4, 'rut' => '12345678-5', 'nombre' => 'María José', 'apellido_paterno' => 'de la Fuente',
            'apellido_materno' => '', 'email' => 'mj@estudiante.ipss.cl', 'titulo' => 'final',
        ],
    ]);
});

test('reconoce los encabezados sin importar mayúsculas, tildes, espacios ni el orden, y la columna repetida no pisa la primera', function () {
    $filas = ListaTaller::leer("Correo,RUN,  APELLIDO   PATERNO ,Nombre,E-mail\n"
        ."ana@estudiante.ipss.cl,20000001-1,\"Rojas, de Soto\",Ana,otro@gmail.com\n");

    expect($filas)->toBe([[
        'linea' => 2, 'rut' => '20000001-1', 'nombre' => 'Ana', 'apellido_paterno' => 'Rojas, de Soto',
        'apellido_materno' => '', 'email' => 'ana@estudiante.ipss.cl', 'titulo' => '',
    ]]);
});

test('acepta la planilla separada con tabulaciones y otros nombres de columna', function () {
    $filas = ListaTaller::leer("Primer apellido\tNombres\tSegundo apellido\tRUT\tCorreo institucional\tTítulo\n"
        ."Rojas\tAna\tSoto\t20000001-1\tANA@ESTUDIANTE.IPSS.CL\tFínal\n");

    expect($filas[0])->toMatchArray([
        'rut' => '20000001-1', 'nombre' => 'Ana', 'apellido_paterno' => 'Rojas', 'apellido_materno' => 'Soto',
        'email' => 'ana@estudiante.ipss.cl', 'titulo' => 'final',
    ]);
});

test('convierte a UTF-8 la planilla que Excel guarda en Windows-1252 («CSV delimitado por comas»)', function () {
    $contenido = mb_convert_encoding("RUT;Nombres;Apellido paterno;Correo\n20000001-1;IÑAKI;Muñoz;inaki@estudiante.ipss.cl\n", 'Windows-1252', 'UTF-8');

    $fila = ListaTaller::leer($contenido)[0];

    expect(mb_check_encoding($contenido, 'UTF-8'))->toBeFalse()
        ->and([$fila['nombre'], $fila['apellido_paterno']])->toBe(['Iñaki', 'Muñoz']);
});

test('rechaza la planilla que no sirve, con el motivo', function (string $contenido, string $mensaje) {
    expect(errorDeValidacion(ListaTaller::ERROR, fn () => ListaTaller::leer($contenido)))->toBe($mensaje);
})->with([
    'le falta una columna' => ["RUT;Nombres;Correo\n20000001-1;Ana;ana@estudiante.ipss.cl\n", faltaEnLaLista('Falta la columna «Apellido paterno».')],
    'le faltan varias' => ["Nombre;Apellido\nAna;Rojas\n", faltaEnLaLista('Faltan las columnas «RUT», «Apellido paterno», «Correo».')],
    'solo trae los encabezados' => [ListaTaller::plantilla(), 'La planilla no tiene estudiantes: debe tener la fila de encabezados y una fila por estudiante.'],
    'solo trae filas vacías' => [";;;\r\n;;;\r\n", 'La planilla no tiene estudiantes: debe tener la fila de encabezados y una fila por estudiante.'],
    'está vacía' => ['', 'La planilla no tiene estudiantes: debe tener la fila de encabezados y una fila por estudiante.'],
]);

test('acepta hasta 500 estudiantes por planilla', function () {
    $filas = str_repeat("20000001-1;Ana;Rojas;;ana@estudiante.ipss.cl;\n", ListaTaller::MAX_FILAS);

    expect(ListaTaller::leer(ListaTaller::plantilla().$filas))->toHaveCount(500)
        ->and(errorDeValidacion(ListaTaller::ERROR, fn () => ListaTaller::leer(ListaTaller::plantilla().$filas."20000002-K;Beto;Soto;;beto@estudiante.ipss.cl;\n")))
        ->toBe('La lista tiene más de 500 estudiantes. Divídela en varias planillas y súbelas una a una.');
});
