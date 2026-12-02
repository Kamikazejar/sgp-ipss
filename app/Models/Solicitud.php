<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Solicitud de práctica (el "expediente" del estudiante).
 *
 * El estado actual NO es una columna: es el último registro de historial_estados
 * (mayor id). Se obtiene con la relación ultimoHistorial y el accessor estado_actual.
 */
class Solicitud extends Model
{
    protected $table = 'solicitudes';

    protected $fillable = [
        'folio',
        'estudiante_id',
        'periodo_id',
        'modalidad_id',
        'supervisor_id',
        'centro_practica_id',
        'cargo',
        'horario',
        'contrato_indefinido',
        'descripcion_funciones',
        'fecha_inicio_practica',
        'fecha_termino_practica',
        'horas_comprometidas',
        'titulo_intermedio',
    ];

    protected function casts(): array
    {
        return [
            'contrato_indefinido' => 'boolean',
            'fecha_inicio_practica' => 'date',
            'fecha_termino_practica' => 'date',
            'horas_comprometidas' => 'integer',
            'titulo_intermedio' => 'boolean',
        ];
    }

    /**
     * El folio visible (ej. "2026-T3-00042") usa el id, que solo se conoce después
     * del INSERT: se guarda un valor temporal único y se reemplaza al crear.
     */
    protected static function booted(): void
    {
        static::creating(function (Solicitud $solicitud) {
            $solicitud->folio ??= 'TMP-'.Str::uuid();
        });

        static::created(function (Solicitud $solicitud) {
            if (str_starts_with($solicitud->folio, 'TMP-')) {
                $periodo = $solicitud->periodo()->firstOrFail();

                $solicitud->forceFill([
                    'folio' => sprintf('%d-T%d-%05d', $periodo->anio, $periodo->trimestre, $solicitud->id),
                ])->saveQuietly();
            }
        });
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoAcademico::class, 'periodo_id');
    }

    public function modalidad(): BelongsTo
    {
        return $this->belongsTo(Modalidad::class, 'modalidad_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(Supervisor::class, 'supervisor_id');
    }

    public function centroPractica(): BelongsTo
    {
        return $this->belongsTo(CentroPractica::class, 'centro_practica_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'solicitud_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstado::class, 'solicitud_id')->orderBy('id');
    }

    public function ultimoHistorial(): HasOne
    {
        return $this->hasOne(HistorialEstado::class, 'solicitud_id')->latestOfMany('id');
    }

    protected function estadoActual(): Attribute
    {
        return Attribute::get(fn () => $this->ultimoHistorial?->estado);
    }

    /**
     * Todo lo que muestra la pantalla de detalle (estudiante y coordinación).
     */
    public function scopeConDetalle(Builder $query): Builder
    {
        return $query->with([
            'modalidad',
            'periodo',
            'estudiante.usuario',
            'estudiante.carrera',
            'estudiante.comuna.region',
            'centroPractica.comuna.region',
            'supervisor',
            'documentos.tipoDocumento',
            'historial.estado',
            'historial.usuario',
            'ultimoHistorial.estado',
        ]);
    }

    public function scopeConEstado(Builder $query, string ...$codigos): Builder
    {
        return $query->whereHas('ultimoHistorial', function (Builder $historial) use ($codigos) {
            $historial->whereHas('estado', fn (Builder $estado) => $estado->whereIn('codigo', $codigos));
        });
    }

    /**
     * Solicitudes que impiden inscribir una nueva en el periodo dado:
     * - cualquiera que siga en proceso (estado no final), de cualquier periodo;
     * - una aprobada en ese mismo periodo.
     * Una rechazada nunca bloquea. Una aprobada de otro periodo tampoco: un estudiante
     * de Ingeniería puede titularse primero con el título intermedio y después con el final.
     */
    public function scopeBloqueantes(Builder $query, PeriodoAcademico $periodo): Builder
    {
        return $query->where(function (Builder $query) use ($periodo) {
            $query
                ->whereHas('ultimoHistorial', function (Builder $historial) {
                    $historial->whereHas('estado', fn (Builder $estado) => $estado->where('es_final', false));
                })
                ->orWhere(function (Builder $query) use ($periodo) {
                    $query->where('periodo_id', $periodo->id)->conEstado(Estado::APROBADA);
                });
        });
    }

    /**
     * La solicitud que impide al estudiante inscribir otra en el periodo dado, o null.
     */
    public static function bloqueanteDe(Estudiante $estudiante, PeriodoAcademico $periodo): ?self
    {
        return static::where('estudiante_id', $estudiante->id)
            ->bloqueantes($periodo)
            ->with(['periodo', 'ultimoHistorial.estado'])
            ->latest('id')
            ->first();
    }

    /**
     * Por qué esta solicitud (una de las bloqueantes) impide inscribir otra en el periodo
     * dado, y qué debe hacer el estudiante. Distingue el caso raro de una solicitud de otro
     * periodo que quedó abierta: solo coordinación puede cerrarla.
     *
     * @return array{titulo: string, mensaje: string}
     */
    public function motivoBloqueo(PeriodoAcademico $periodo): array
    {
        $estado = $this->estado_actual;

        if ($estado->codigo === Estado::APROBADA) {
            return [
                'titulo' => 'Tu solicitud de este periodo ya fue aprobada',
                'mensaje' => "Tu solicitud N.º {$this->folio} ya fue aprobada en el periodo {$periodo->nombre}. "
                    .'No puedes inscribir otra práctica en el mismo periodo.',
            ];
        }

        if ($this->periodo_id !== $periodo->id) {
            return [
                'titulo' => 'Tienes una solicitud abierta de otro periodo',
                'mensaje' => "Tu solicitud N.º {$this->folio} del periodo {$this->periodo->nombre} sigue abierta "
                    ."(estado «{$estado->nombre}»). Debe cerrarse antes de inscribir una nueva: "
                    .'contacta a coordinación académica para que la cierre.',
            ];
        }

        return [
            'titulo' => 'Ya tienes una solicitud en curso',
            'mensaje' => "Tu solicitud N.º {$this->folio} está en curso (estado «{$estado->nombre}»). "
                .'No puedes enviar otra inscripción mientras siga en proceso. Si es rechazada, podrás inscribirte de nuevo.',
        ];
    }

    /**
     * Solicitudes de estudiantes de las carreras indicadas (alcance del coordinador).
     */
    public function scopeDeCarreras(Builder $query, iterable $carreraIds): Builder
    {
        return $query->whereHas('estudiante', fn (Builder $estudiante) => $estudiante->whereIn('carrera_id', $carreraIds));
    }
}
