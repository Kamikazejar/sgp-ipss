<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mensajes de la revisión de una solicitud: las correcciones que pide el revisor, el
 * motivo del rechazo y la respuesta del estudiante a las correcciones. El detalle es
 * texto con formato (HTML saneado por App\Support\TextoEnriquecido); en una respuesta
 * puede quedar vacío si el estudiante solo reemplazó documentos.
 *
 * usuario_id es quien escribió el mensaje: el revisor o, en las respuestas, el estudiante.
 * Una corrección queda "resuelta" cuando el estudiante la responde.
 */
class Observacion extends Model
{
    public const TIPO_CORRECCION = 'observacion';

    public const TIPO_MOTIVO_RECHAZO = 'motivo_rechazo';

    public const TIPO_RESPUESTA = 'respuesta_estudiante';

    protected $table = 'observaciones';

    protected $fillable = [
        'solicitud_id',
        'documento_id',
        'usuario_id',
        'tipo',
        'detalle',
        'resuelta',
    ];

    protected function casts(): array
    {
        return [
            'resuelta' => 'boolean',
        ];
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(Documento::class, 'documento_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** Archivos de evidencia que adjuntó el revisor (opcionales). */
    public function adjuntos(): HasMany
    {
        return $this->hasMany(AdjuntoObservacion::class, 'observacion_id')->orderBy('id');
    }

    public function titulo(): string
    {
        return match ($this->tipo) {
            self::TIPO_MOTIVO_RECHAZO => 'Motivo del rechazo',
            self::TIPO_RESPUESTA => 'Respuesta del estudiante',
            default => 'Correcciones solicitadas',
        };
    }
}
