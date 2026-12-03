<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de auditoría. Solo se agregan filas: no se editan ni se borran.
 * "entidad" (tabla) + "registro_id" apuntan al registro afectado, sin FK.
 */
class BitacoraAuditoria extends Model
{
    protected $table = 'bitacora_auditoria';

    /** La tabla solo tiene created_at. */
    public const UPDATED_AT = null;

    protected $fillable = [
        'usuario_id',
        'accion',
        'entidad',
        'registro_id',
        'ip',
        'user_agent',
        'detalle',
    ];

    protected function casts(): array
    {
        return [
            'detalle' => 'array',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /**
     * Anota una acción sobre un registro, con la IP y el navegador de la petición actual.
     * Sin $usuarioId se usa el usuario autenticado.
     */
    public static function registrar(string $accion, Model $registro, array $detalle = [], ?int $usuarioId = null): self
    {
        $peticion = request();

        return static::create([
            'usuario_id' => $usuarioId ?? $peticion->user()?->getKey(),
            'accion' => $accion,
            'entidad' => $registro->getTable(),
            'registro_id' => $registro->getKey(),
            'ip' => $peticion->ip(),
            'user_agent' => $peticion->userAgent(),
            'detalle' => $detalle ?: null,
        ]);
    }
}
