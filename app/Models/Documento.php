<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
}
