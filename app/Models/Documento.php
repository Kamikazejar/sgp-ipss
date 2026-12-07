<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Documento de una solicitud, con control de versiones: cuando el estudiante corrige
 * un documento, el nuevo apunta al que reemplaza (documento_anterior_id). La versión
 * anterior se conserva, pero solo se muestran las vigentes (las no reemplazadas).
 */
class Documento extends Model
{
    // Disco privado: los archivos solo se entregan por rutas autenticadas.
    public const DISCO = 'local';

    protected $table = 'documentos';

    protected $fillable = [
        'solicitud_id',
        'tipo_documento_id',
        'subido_por',
        'documento_anterior_id',
        'nombre_original',
        'ruta_almacenamiento',
        'mime_type',
        'tamano_kb',
        'hash_sha256',
        'estado_revision',
    ];

    protected function casts(): array
    {
        return [
            'tamano_kb' => 'integer',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    public function tipoDocumento(): BelongsTo
    {
        return $this->belongsTo(TipoDocumento::class, 'tipo_documento_id');
    }

    public function subidoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'subido_por');
    }

    /** La versión que este documento reemplazó. */
    public function anterior(): BelongsTo
    {
        return $this->belongsTo(self::class, 'documento_anterior_id');
    }

    /** La versión que reemplazó a este documento (null si sigue vigente). */
    public function reemplazo(): HasOne
    {
        return $this->hasOne(self::class, 'documento_anterior_id');
    }

    /** Documentos que nadie reemplazó: los que se muestran y se revisan. */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereDoesntHave('reemplazo');
    }

    /** Si es una versión corregida (reemplaza a otra). */
    public function esCorreccion(): bool
    {
        return $this->documento_anterior_id !== null;
    }
}
