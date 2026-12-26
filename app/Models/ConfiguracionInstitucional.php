<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Datos de la institución que usan los documentos que emite la plataforma (carta de
 * presentación con el seguro escolar) y los avisos (instrucciones de EVA). Una fila por
 * clave; se editan en "Configuración institucional" (solo el administrador).
 *
 * Las imágenes (logo, timbre, firmas) se guardan en el disco privado y se muestran
 * incrustadas (data URI): no hay una ruta pública para descargarlas.
 */
class ConfiguracionInstitucional extends Model
{
    public const TEXTO = 'texto';

    public const IMAGEN = 'imagen';

    /** Carpeta de las imágenes en el disco privado (Documento::DISCO). */
    public const CARPETA = 'configuracion';

    /** Peso máximo de cada imagen. */
    public const IMAGEN_MAX_KB = 2048;

    /**
     * Área de la práctica que dice la carta de cada carrera («realizada en el Área de …»). No se
     * edita en la pantalla: la escribe quien aprueba una convencional y queda guardada para
     * proponerla la próxima vez (una fila por carrera: carta_area_carrera_{código}).
     */
    public const PREFIJO_AREA_CARRERA = 'carta_area_carrera_';

    /**
     * Claves que se configuran en la pantalla, por sección y en orden.
     * 'largo' = se escribe en un área de texto; 'carta' = la carta de presentación la necesita
     * (el texto es cómo se nombra en el aviso de lo que falta).
     */
    public const CLAVES = [
        'nombre_institucion' => ['seccion' => 'Institución', 'etiqueta' => 'Nombre de la institución', 'tipo' => self::TEXTO, 'obligatorio' => true],
        'rut_institucion' => ['seccion' => 'Institución', 'etiqueta' => 'RUT de la institución', 'tipo' => self::TEXTO],
        'ciudad' => ['seccion' => 'Institución', 'etiqueta' => 'Ciudad (para la fecha de la carta)', 'tipo' => self::TEXTO, 'obligatorio' => true],
        'logo' => ['seccion' => 'Institución', 'etiqueta' => 'Logo', 'tipo' => self::IMAGEN, 'carta' => 'el logo'],
        'timbre' => ['seccion' => 'Institución', 'etiqueta' => 'Timbre', 'tipo' => self::IMAGEN],

        'firmante_1_nombre' => ['seccion' => 'Firmas de la carta', 'etiqueta' => 'Nombre de quien firma', 'tipo' => self::TEXTO, 'carta' => 'el nombre de quien firma'],
        'firmante_1_cargo' => ['seccion' => 'Firmas de la carta', 'etiqueta' => 'Cargo', 'tipo' => self::TEXTO, 'carta' => 'el cargo de quien firma'],
        'firmante_1_firma' => ['seccion' => 'Firmas de la carta', 'etiqueta' => 'Firma', 'tipo' => self::IMAGEN, 'carta' => 'la firma'],
        'firmante_2_nombre' => ['seccion' => 'Segunda firma (opcional)', 'etiqueta' => 'Nombre de quien firma', 'tipo' => self::TEXTO],
        'firmante_2_cargo' => ['seccion' => 'Segunda firma (opcional)', 'etiqueta' => 'Cargo', 'tipo' => self::TEXTO],
        'firmante_2_firma' => ['seccion' => 'Segunda firma (opcional)', 'etiqueta' => 'Firma', 'tipo' => self::IMAGEN],

        'carta_materia' => ['seccion' => 'Carta de presentación', 'etiqueta' => 'Materia (MAT.)', 'tipo' => self::TEXTO, 'largo' => true, 'obligatorio' => true],
        'carta_distribucion' => ['seccion' => 'Carta de presentación', 'etiqueta' => 'Distribución (una por línea)', 'tipo' => self::TEXTO, 'largo' => true],

        'eva_url' => ['seccion' => 'EVA', 'etiqueta' => 'Dirección de EVA', 'tipo' => self::TEXTO],
        'eva_instrucciones' => ['seccion' => 'EVA', 'etiqueta' => 'Instrucciones para el periodo en EVA (convalidaciones aprobadas)', 'tipo' => self::TEXTO, 'largo' => true],
    ];

    protected $table = 'configuracion_institucional';

    protected $fillable = [
        'clave',
        'valor',
        'tipo_valor',
        'actualizado_por',
    ];

    /** Valor de una clave (NULL si no está configurada). */
    public static function valor(string $clave): ?string
    {
        $valor = static::where('clave', $clave)->value('valor');

        return $valor === '' ? null : $valor;
    }

    /** @return array<string, string|null> Todas las claves con su valor. */
    public static function valores(): array
    {
        return array_merge(
            array_fill_keys(array_keys(self::CLAVES), null),
            static::pluck('valor', 'clave')->all(),
        );
    }

    /** Imagen de una clave como data URI, para incrustarla en una página. NULL si no hay. */
    public static function imagen(string $clave): ?string
    {
        $ruta = static::valor($clave);

        if (! $ruta || ! Storage::disk(Documento::DISCO)->exists($ruta)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($ruta, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            default => 'image/jpeg',
        };

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk(Documento::DISCO)->get($ruta));
    }

    /** @return list<string> Etiquetas de lo que la carta de presentación necesita y aún falta. */
    public static function faltantesParaLaCarta(): array
    {
        $valores = static::valores();

        return collect(self::CLAVES)
            ->filter(fn (array $definicion, string $clave) => isset($definicion['carta']) && blank($valores[$clave]))
            ->map(fn (array $definicion) => $definicion['carta'])
            ->values()
            ->all();
    }

    /** Última área que se usó en la carta de un estudiante de esta carrera (NULL si nunca). */
    public static function areaDeCarrera(Carrera $carrera): ?string
    {
        return static::valor(self::PREFIJO_AREA_CARRERA.$carrera->codigo);
    }

    public static function recordarAreaDeCarrera(Carrera $carrera, string $area, Usuario $usuario): void
    {
        static::updateOrCreate(['clave' => self::PREFIJO_AREA_CARRERA.$carrera->codigo], [
            'valor' => $area,
            'tipo_valor' => self::TEXTO,
            'actualizado_por' => $usuario->id,
        ]);
    }

    public function actualizadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'actualizado_por');
    }
}
