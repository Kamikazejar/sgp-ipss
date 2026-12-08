<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de cada aviso a un usuario, una fila por canal: "plataforma" (se muestra
 * en su panel hasta que abre la solicitud: leida_en) y "correo" (dice si el correo
 * llegó al servidor de correo o falló).
 *
 * Al estudiante se le avisa por ambos canales. Al funcionario que pidió una corrección,
 * solo por correo cuando el estudiante responde: en el panel de gestión, las respuestas
 * por revisar se ven para todos los funcionarios a cargo (no son avisos personales).
 * La auditoría de quién hizo qué está en la bitácora.
 */
class Notificacion extends Model
{
    /** Trae un mensaje del revisor (corrección o motivo del rechazo). */
    public const TIPO_OBSERVACION = 'observacion';

    public const TIPO_CAMBIO_ESTADO = 'cambio_estado';

    /** El estudiante respondió las correcciones (aviso a quien las pidió). */
    public const TIPO_RESPUESTA = 'respuesta_estudiante';

    /** Convalidación aprobada: subir el RTM final a EVA al inicio del trimestre (App\Actions\EnviarRecordatoriosRtm). */
    public const TIPO_RECORDATORIO_RTM = 'recordatorio_rtm';

    public const CANAL_PLATAFORMA = 'plataforma';

    public const CANAL_CORREO = 'correo';

    public const ENVIO_PENDIENTE = 'pendiente';

    public const ENVIO_ENVIADO = 'enviado';

    public const ENVIO_ERROR = 'error';

    protected $table = 'notificaciones';

    protected $fillable = [
        'usuario_id',
        'solicitud_id',
        'tipo',
        'asunto',
        'mensaje',
        'canal',
        'estado_envio',
        'enviada_en',
        'leida_en',
        'programada_para',
    ];

    protected function casts(): array
    {
        return [
            'enviada_en' => 'datetime',
            'leida_en' => 'datetime',
            'programada_para' => 'datetime',
        ];
    }

    /** Avisos de la plataforma que el usuario todavía no ve. */
    public function scopePendientesDe(Builder $query, Usuario $usuario): Builder
    {
        return $query->where('usuario_id', $usuario->id)
            ->where('canal', self::CANAL_PLATAFORMA)
            ->whereNull('leida_en');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }
}
