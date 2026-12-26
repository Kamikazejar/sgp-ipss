<?php

namespace App\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lee la lista de estudiantes del Taller de Integración que sube Coordinación (HU-05): una
 * planilla .csv con una fila por estudiante, como la guarda Excel («CSV UTF-8» o «CSV
 * delimitado por comas», que en Chile separa con punto y coma). Los encabezados se reconocen
 * sin importar mayúsculas, tildes ni el orden de las columnas.
 */
final class ListaTaller
{
    /** Los encabezados de la plantilla, en orden. «Apellido materno» y «Título» son opcionales. */
    public const ENCABEZADOS = ['RUT', 'Nombres', 'Apellido paterno', 'Apellido materno', 'Correo', 'Título'];

    public const MAX_FILAS = 500;

    public const ERROR = 'lista';

    /** Columna => encabezados aceptados (en minúsculas y sin tildes). */
    private const COLUMNAS = [
        'rut' => ['rut', 'run'],
        'nombre' => ['nombres', 'nombre'],
        'apellido_paterno' => ['apellido paterno', 'paterno', 'primer apellido'],
        'apellido_materno' => ['apellido materno', 'materno', 'segundo apellido'],
        'email' => ['correo', 'correo institucional', 'email', 'e-mail', 'mail'],
        'titulo' => ['titulo'],
    ];

    private const OBLIGATORIAS = ['rut' => 'RUT', 'nombre' => 'Nombres', 'apellido_paterno' => 'Apellido paterno', 'email' => 'Correo'];

    /**
     * @return list<array{linea: int, rut: string, nombre: string, apellido_paterno: string, apellido_materno: string, email: string, titulo: string}>
     *
     * @throws ValidationException Si el archivo no tiene las columnas, no tiene filas o tiene demasiadas.
     */
    public static function leer(string $contenido): array
    {
        $contenido = self::enUtf8($contenido);

        $archivo = fopen('php://temp', 'r+');
        fwrite($archivo, $contenido);
        rewind($archivo);

        $separador = self::separador(strtok($contenido, "\r\n") ?: '');
        $columnas = null;
        $filas = [];
        $linea = 0;

        while (($celdas = fgetcsv($archivo, null, $separador, '"', '')) !== false) {
            $linea++;
            $celdas = array_map(fn ($celda) => trim((string) $celda), $celdas);

            if (implode('', $celdas) === '') {
                continue; // Fila vacía (Excel suele dejar algunas al final).
            }

            if ($columnas === null) {
                $columnas = self::columnas($celdas);

                continue;
            }

            if (count($filas) === self::MAX_FILAS) {
                fclose($archivo);

                self::fallar('La lista tiene más de '.self::MAX_FILAS.' estudiantes. Divídela en varias planillas y súbelas una a una.');
            }

            $fila = ['linea' => $linea];

            foreach (array_keys(self::COLUMNAS) as $clave) {
                $fila[$clave] = isset($columnas[$clave]) ? ($celdas[$columnas[$clave]] ?? '') : '';
            }

            foreach (['nombre', 'apellido_paterno', 'apellido_materno'] as $clave) {
                $fila[$clave] = self::nombrePropio($fila[$clave]);
            }

            $fila['email'] = mb_strtolower($fila['email']);
            $fila['titulo'] = mb_strtolower(Str::ascii($fila['titulo']));
            $filas[] = $fila;
        }

        fclose($archivo);

        if ($columnas === null || $filas === []) {
            self::fallar('La planilla no tiene estudiantes: debe tener la fila de encabezados y una fila por estudiante.');
        }

        return $filas;
    }

    /** La plantilla vacía, con los encabezados, para abrir en Excel. */
    public static function plantilla(): string
    {
        return "\u{FEFF}".implode(';', self::ENCABEZADOS)."\r\n";
    }

    /** Excel guarda «CSV delimitado por comas» en Windows-1252; «CSV UTF-8», con BOM. */
    private static function enUtf8(string $contenido): string
    {
        if (str_starts_with($contenido, "\u{FEFF}")) {
            return substr($contenido, 3);
        }

        return mb_check_encoding($contenido, 'UTF-8') ? $contenido : mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
    }

    /** El separador más usado en la fila de encabezados: punto y coma (Excel en español), coma o tabulación. */
    private static function separador(string $encabezados): string
    {
        $cuentas = [';' => substr_count($encabezados, ';'), ',' => substr_count($encabezados, ','), "\t" => substr_count($encabezados, "\t")];
        arsort($cuentas);

        return (string) array_key_first($cuentas);
    }

    /**
     * Columna => posición en la fila, según los encabezados.
     *
     * @param  list<string>  $encabezados
     * @return array<string, int>
     */
    private static function columnas(array $encabezados): array
    {
        $columnas = [];

        foreach ($encabezados as $posicion => $encabezado) {
            $normal = preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii($encabezado)));

            foreach (self::COLUMNAS as $clave => $aceptados) {
                if (! isset($columnas[$clave]) && in_array($normal, $aceptados, true)) {
                    $columnas[$clave] = $posicion;
                }
            }
        }

        $faltan = array_values(array_diff_key(self::OBLIGATORIAS, $columnas));

        if ($faltan !== []) {
            self::fallar((count($faltan) === 1 ? 'Falta la columna «'.$faltan[0].'».' : 'Faltan las columnas «'.implode('», «', $faltan).'».')
                .' La primera fila debe tener los encabezados: '.implode('; ', self::ENCABEZADOS).' (descarga la plantilla).');
        }

        return $columnas;
    }

    /** «JUAN PABLO» → «Juan Pablo»; si ya viene con mayúsculas y minúsculas, se respeta. */
    private static function nombrePropio(string $nombre): string
    {
        $nombre = preg_replace('/\s+/u', ' ', $nombre);

        return $nombre !== '' && mb_strtoupper($nombre) === $nombre ? mb_convert_case($nombre, MB_CASE_TITLE) : $nombre;
    }

    private static function fallar(string $mensaje): never
    {
        throw ValidationException::withMessages([self::ERROR => $mensaje]);
    }
}
