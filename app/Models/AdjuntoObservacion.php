<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Archivo que el revisor adjunta a una observación (por ejemplo, una captura que
 * muestra qué corregir). Se guarda en el disco privado y solo se entrega por rutas
 * autenticadas, al revisor y al estudiante dueño de la solicitud.
 */
class AdjuntoObservacion extends Model
{
    public const DISCO = Documento::DISCO;

    /** Archivos por observación. */
    public const MAXIMO = 5;

    public const TAMANO_MAX_KB = 10240;

    public const EXTENSIONES = ['pdf', 'jpg', 'jpeg', 'png'];

    protected $table = 'adjuntos_observacion';

    protected $fillable = [
        'observacion_id',
        'nombre_original',
        'ruta_almacenamiento',
        'mime_type',
        'tamano_kb',
        'hash_sha256',
    ];

    protected function casts(): array
    {
        return [
            'tamano_kb' => 'integer',
        ];
    }

    public function observacion(): BelongsTo
    {
        return $this->belongsTo(Observacion::class, 'observacion_id');
    }

    /** Tamaño para mostrar: "850 KB" o "2,4 MB". */
    public function tamanoLegible(): string
    {
        return $this->tamano_kb < 1024
            ? number_format($this->tamano_kb, 0, ',', '.').' KB'
            : number_format($this->tamano_kb / 1024, 1, ',', '.').' MB';
    }
}
