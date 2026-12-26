<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Carta de presentación de una práctica convencional aprobada, con la constancia del seguro
 * escolar (Ley 16.744). Se emite una sola vez, al aprobar (App\Actions\EmitirCartaPresentacion),
 * y queda congelada: es una página guardada en el disco privado (su Documento).
 */
class SeguroEscolar extends Model
{
    public const ENVIO_PENDIENTE = 'pendiente';

    protected $table = 'seguros_escolares';

    protected $fillable = [
        'solicitud_id',
        'documento_id',
        'numero_carta',
        'emitido_en',
        'estado_envio',
        'enviado_en',
    ];

    protected function casts(): array
    {
        return [
            'emitido_en' => 'datetime',
            'enviado_en' => 'datetime',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    /** La carta guardada (HTML). */
    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }
}
