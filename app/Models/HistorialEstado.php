<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialEstado extends Model
{
    // La tabla solo registra cuándo ocurrió el cambio (sin updated_at).
    public const UPDATED_AT = null;

    protected $table = 'historial_estados';

    protected $fillable = [
        'solicitud_id',
        'estado_id',
        'usuario_id',
        'comentario',
    ];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    public function estado(): BelongsTo
    {
        return $this->belongsTo(Estado::class, 'estado_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
