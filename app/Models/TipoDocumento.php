<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tipo de documento que sube el estudiante (o que genera el sistema, como la carta).
 *
 * Los que sube el estudiante pueden tener una plantilla descargable (Word, Excel o PDF)
 * que la coordinación reemplaza desde la plataforma (TemplateController). El archivo se
 * guarda en el disco privado y se descarga por una ruta con sesión.
 */
class TipoDocumento extends Model
{
    /** Carpeta de las plantillas dentro del disco privado (Documento::DISCO). */
    public const PLANTILLA_CARPETA = 'plantillas';

    /** 10 MB, como los documentos del estudiante. */
    public const PLANTILLA_MAX_KB = 10240;

    /**
     * Documentos con plantilla de la institución: la pantalla de plantillas los muestra
     * siempre, aunque aún no se suba el archivo. Los demás aparecen solo mientras tengan
     * plantilla; se agregan desde «Agregar otra plantilla».
     */
    public const CON_PLANTILLA_FIJA = ['ficha_inscripcion', 'rtm_inicial'];

    /**
     * Documentos del formulario oficial «Inscripción Proceso de Título» (TipoDocumentoSeeder).
     * Qué modalidades los piden lo define ese formulario: la pantalla de plantillas no lo cambia.
     * Los demás se crean en «Agregar otra plantilla», que pregunta en qué modalidades pedirlos.
     */
    public const DEL_FORMULARIO_OFICIAL = [
        'ficha_inscripcion',
        'cert_antiguedad',
        'cert_cotizaciones',
        'rtm_inicial',
        'inicio_actividades_sii',
        'doc_tributario_ventas',
        'contrato_servicios',
    ];

    /** Carta de presentación con el seguro escolar: la genera la plataforma al aprobar una convencional. */
    public const CARTA_PRESENTACION = 'carta_presentacion';

    /** Formatos de plantilla aceptados: extensión => tipo de contenido con que se descarga. */
    public const PLANTILLA_FORMATOS = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'pdf' => 'application/pdf',
    ];

    protected $table = 'tipos_documentos';

    protected $fillable = [
        'codigo',
        'nombre',
        'extension_permitida',
        'tamano_max_kb',
        'generado_por_sistema',
        'plantilla_ruta',
        'plantilla_nombre',
        'plantilla_actualizada_en',
        'plantilla_actualizada_por',
    ];

    protected function casts(): array
    {
        return [
            'tamano_max_kb' => 'integer',
            'generado_por_sistema' => 'boolean',
            'plantilla_actualizada_en' => 'datetime',
        ];
    }

    public function modalidades(): BelongsToMany
    {
        return $this->belongsToMany(Modalidad::class, 'modalidad_tipo_documento', 'tipo_documento_id', 'modalidad_id')
            ->withPivot('obligatorio', 'grupo_alternativo', 'orden', 'instrucciones');
    }

    public function plantillaActualizadaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'plantilla_actualizada_por');
    }

    /**
     * El tipo de la carta de presentación. Lo crea TipoDocumentoSeeder; si una base de datos
     * aún no lo tiene, se crea aquí al emitir la primera carta (sin volver a sembrar).
     */
    public static function cartaPresentacion(): self
    {
        return static::firstOrCreate(['codigo' => self::CARTA_PRESENTACION], [
            'nombre' => 'Carta de presentación',
            'extension_permitida' => 'html',
            'tamano_max_kb' => self::PLANTILLA_MAX_KB,
            'generado_por_sistema' => true,
        ]);
    }

    /** Los que sube el estudiante (no la carta ni otros generados por el sistema). */
    public function scopeSubibles(Builder $query): void
    {
        $query->where('generado_por_sistema', false);
    }

    /** Los que tienen una plantilla para descargar. */
    public function scopeConPlantilla(Builder $query): void
    {
        $query->subibles()->whereNotNull('plantilla_ruta');
    }

    /** Los que muestra la pantalla de plantillas: la ficha, el RTM y los que tengan plantilla. */
    public function scopeEnPantallaDePlantillas(Builder $query): void
    {
        $query->subibles()->where(fn (Builder $query) => $query
            ->whereIn('codigo', self::CON_PLANTILLA_FIJA)
            ->orWhereNotNull('plantilla_ruta'));
    }

    /** Los que se pueden elegir en «Agregar otra plantilla»: sin plantilla y sin recuadro fijo. */
    public function scopeParaAgregarPlantilla(Builder $query): void
    {
        $query->subibles()->whereNull('plantilla_ruta')->whereNotIn('codigo', self::CON_PLANTILLA_FIJA);
    }

    /** El de ese nombre, sin distinguir mayúsculas («Certificado de notas» = «certificado de notas»). */
    public function scopeConNombre(Builder $query, string $nombre): void
    {
        $query->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)]);
    }

    public function tieneRecuadroFijo(): bool
    {
        return in_array($this->codigo, self::CON_PLANTILLA_FIJA, true);
    }

    public function esDelFormularioOficial(): bool
    {
        return in_array($this->codigo, self::DEL_FORMULARIO_OFICIAL, true);
    }

    public function tienePlantilla(): bool
    {
        return ! $this->generado_por_sistema && $this->plantilla_ruta !== null;
    }

    /** Tipo de contenido de la descarga, según la extensión del archivo guardado. */
    public function plantillaTipoContenido(): string
    {
        $extension = strtolower(pathinfo((string) $this->plantilla_ruta, PATHINFO_EXTENSION));

        return self::PLANTILLA_FORMATOS[$extension] ?? 'application/octet-stream';
    }

    /** «Word», «Excel» o «PDF», para el enlace de descarga. */
    public function plantillaFormato(): string
    {
        return match (strtolower(pathinfo((string) $this->plantilla_ruta, PATHINFO_EXTENSION))) {
            'docx' => 'Word',
            'xlsx' => 'Excel',
            'pdf' => 'PDF',
            default => 'archivo',
        };
    }
}
