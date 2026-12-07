<?php

namespace App\Support;

use App\Models\TipoDocumento;

/**
 * Reglas y mensajes de un documento que sube el estudiante (un PDF por tipo de
 * documento). Las usan la inscripción (StoreSolicitudRequest) y la respuesta a
 * las correcciones (PracticeTrackingController@responder), para que ambas acepten
 * y rechacen exactamente lo mismo.
 */
final class ReglasDocumento
{
    /** @param  string  $presencia  required, nullable, required_without_all:... */
    public static function reglas(TipoDocumento $tipo, string $presencia): array
    {
        return [
            $presencia,
            'file',
            'extensions:'.$tipo->extension_permitida,
            'mimes:'.$tipo->extension_permitida,
            'max:'.$tipo->tamano_max_kb,
        ];
    }

    /** Mensajes del campo (documentos.{codigo}), sin los de presencia. */
    public static function mensajes(TipoDocumento $tipo, string $campo): array
    {
        $megas = self::megas($tipo);

        return [
            $campo.'.file' => ':Attribute no se pudo cargar. Inténtalo de nuevo.',
            // El servidor cortó la subida (límite de PHP) antes de que llegara a la aplicación.
            $campo.'.uploaded' => ':Attribute no se pudo cargar. Verifica que sea un PDF de máximo '.$megas.' MB e inténtalo de nuevo.',
            $campo.'.extensions' => ':Attribute debe ser un archivo PDF.',
            $campo.'.mimes' => ':Attribute debe ser un archivo PDF.',
            $campo.'.max' => ':Attribute no puede superar los '.$megas.' MB.',
        ];
    }

    /** Nombre del campo en los mensajes: «el documento «Ficha de inscripción»». */
    public static function atributo(TipoDocumento $tipo): string
    {
        return 'el documento «'.$tipo->nombre.'»';
    }

    public static function megas(TipoDocumento $tipo): int
    {
        return (int) round($tipo->tamano_max_kb / 1024);
    }
}
