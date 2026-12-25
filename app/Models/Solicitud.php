<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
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

    /** Comentario del historial de una solicitud inscrita de oficio (App\Actions\InscribirDeOficio). */
    public const COMENTARIO_DE_OFICIO = 'Inscrita de oficio por Coordinación desde la lista del Taller de Integración.';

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

    /** Todos los documentos, incluidas las versiones que el estudiante ya reemplazó. */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'solicitud_id');
    }

    /** Los documentos que se muestran y se revisan: sin las versiones reemplazadas. */
    public function documentosVigentes(): HasMany
    {
        return $this->hasMany(Documento::class, 'solicitud_id')->vigentes()->orderBy('id');
    }

    /**
     * Documentos vigentes en el orden en que la modalidad los pide: un documento
     * corregido queda en el lugar del que reemplazó, no al final. Sin los que genera la
     * plataforma (la carta de presentación tiene su propio recuadro).
     *
     * @return Collection<int, Documento>
     */
    public function documentosEnOrden(): Collection
    {
        $orden = $this->modalidad->requisitos->pluck('id')->flip();

        return $this->documentosVigentes
            ->reject(fn (Documento $documento) => $documento->tipoDocumento->generado_por_sistema)
            ->sortBy(fn (Documento $documento) => $orden[$documento->tipo_documento_id] ?? PHP_INT_MAX)
            ->values();
    }

    /** Carta de presentación con el seguro escolar (solo convencionales aprobadas). */
    public function seguroEscolar(): HasOne
    {
        return $this->hasOne(SeguroEscolar::class, 'solicitud_id');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(HistorialEstado::class, 'solicitud_id')->orderBy('id');
    }

    public function ultimoHistorial(): HasOne
    {
        return $this->hasOne(HistorialEstado::class, 'solicitud_id')->latestOfMany('id');
    }

    /** El primer registro del historial: «Recepcionado» si la inscribió el estudiante, «Aprobada» si es de oficio. */
    public function primerHistorial(): HasOne
    {
        return $this->hasOne(HistorialEstado::class, 'solicitud_id')->oldestOfMany('id');
    }

    /**
     * Inscrita de oficio por Coordinación (HU-05): no la envió el estudiante, nació aprobada.
     * Para listas, cargar antes primerHistorial.estado.
     */
    public function esDeOficio(): bool
    {
        return $this->primerHistorial?->estado?->codigo === Estado::APROBADA;
    }

    /** Las inscritas de oficio (ver esDeOficio): su primer registro del historial es «Aprobada». */
    public function scopeDeOficio(Builder $query): Builder
    {
        return $query->whereHas('primerHistorial', function (Builder $historial) {
            $historial->whereHas('estado', fn (Builder $estado) => $estado->where('codigo', Estado::APROBADA));
        });
    }

    /** «Clínica Tecnológica (Taller de Integración)», con «· de oficio» si Coordinación la inscribió. */
    public function nombreDeModalidad(): string
    {
        return $this->modalidad->nombre.($this->esDeOficio() ? ' · de oficio' : '');
    }

    /** Correcciones pedidas, respuestas del estudiante y motivo de rechazo, lo más reciente primero. */
    public function observaciones(): HasMany
    {
        return $this->hasMany(Observacion::class, 'solicitud_id')->latest('id');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'solicitud_id');
    }

    /** Su inscripción en el Taller de Integración (con el equipo, si es de la Clínica). */
    public function inscrito(): HasOne
    {
        return $this->hasOne(Inscrito::class, 'solicitud_id');
    }

    /** Aprobadas de una modalidad que cursa el Taller en equipo (la Clínica Tecnológica). */
    public function scopeParaEquipos(Builder $query): Builder
    {
        return $query->conEstado(Estado::APROBADA)
            ->whereHas('modalidad', fn (Builder $modalidad) => $modalidad->where('modalidad_taller', Modalidad::TALLER_GRUPAL));
    }

    /** Las de scopeParaEquipos de ese periodo y esa carrera que todavía no están en un equipo. */
    public function scopeSinEquipo(Builder $query, PeriodoAcademico $periodo, int $carreraId): Builder
    {
        return $query->paraEquipos()
            ->where('periodo_id', $periodo->id)
            ->deCarreras([$carreraId])
            ->whereDoesntHave('inscrito', fn (Builder $inscrito) => $inscrito->whereNotNull('grupo_id'));
    }

    /**
     * Aprobadas de ese periodo y esa carrera en una modalidad que cursa el Taller en forma
     * individual (convencional y convalidaciones: HU-01 E2, HU-02 E2).
     */
    public function scopeIndividualesDelTaller(Builder $query, PeriodoAcademico $periodo, int $carreraId): Builder
    {
        return $query->conEstado(Estado::APROBADA)
            ->whereHas('modalidad', fn (Builder $modalidad) => $modalidad->where('modalidad_taller', Modalidad::TALLER_INDIVIDUAL))
            ->where('periodo_id', $periodo->id)
            ->deCarreras([$carreraId]);
    }

    protected function estadoActual(): Attribute
    {
        return Attribute::get(fn () => $this->ultimoHistorial?->estado);
    }

    public function esConvalidacionAprobada(): bool
    {
        return $this->modalidad->esConvalidacion() && $this->estado_actual?->codigo === Estado::APROBADA;
    }

    /**
     * Si a esta convalidación aprobada le toca el recordatorio del RTM final: se aprobó antes
     * de que llegara el momento (PeriodoAcademico::recordatorioRtmDesde). Si se aprobó después,
     * el trimestre ya había empezado y el aviso de aprobación lo dijo: no se le manda otro.
     */
    public function esperaRecordatorioRtm(): bool
    {
        return $this->esConvalidacionAprobada()
            && $this->ultimoHistorial->created_at->lt($this->periodo->recordatorioRtmDesde());
    }

    /** El recordatorio del RTM final ya enviado (su fila del correo), si hay. */
    public function recordatorioRtm(): ?Notificacion
    {
        return $this->notificaciones()
            ->where('tipo', Notificacion::TIPO_RECORDATORIO_RTM)
            ->where('canal', Notificacion::CANAL_CORREO)
            ->first();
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
            'centroPractica',
            'supervisor',
            'modalidad.requisitos',
            'documentosVigentes.tipoDocumento',
            'historial.estado',
            'historial.usuario',
            'ultimoHistorial.estado',
            'primerHistorial.estado',
            'primerHistorial.usuario',
            'observaciones.usuario',
            'observaciones.adjuntos',
            'seguroEscolar',
        ]);
    }

    /**
     * Solicitudes que el funcionario puede ver y revisar: las de estudiantes de las
     * carreras que tiene a cargo (responsables_carrera). El administrador ve todas.
     */
    public function scopeACargoDe(Builder $query, Usuario $usuario): Builder
    {
        if ($usuario->esAdministrador()) {
            return $query;
        }

        return $query->deCarreras($usuario->carrerasACargo()->pluck('carreras.id'));
    }

    /** Las solicitudes del estudiante: su seguimiento no muestra otras (una ajena da 404). */
    public function scopePropiasDe(Builder $query, Usuario $usuario): Builder
    {
        return $query->where('estudiante_id', $usuario->estudiante()->value('id'));
    }

    /**
     * Solicitudes que el estudiante corrigió y nadie ha revisado todavía: volvieron
     * solas a «En revisión» con su respuesta y el último cambio de estado es suyo.
     * Dejan de serlo apenas un revisor pide otra corrección, aprueba o rechaza.
     */
    public function scopeConRespuestaPorRevisar(Builder $query): Builder
    {
        return $query->whereHas('ultimoHistorial', function (Builder $historial) {
            $historial->whereHas('estado', fn (Builder $estado) => $estado->where('codigo', Estado::EN_REVISION))
                ->whereIn('historial_estados.usuario_id', Estudiante::select('usuario_id'));
        });
    }

    /** Lo mismo que scopeConRespuestaPorRevisar, con el historial y el estudiante ya cargados. */
    public function tieneRespuestaPorRevisar(): bool
    {
        return $this->ultimoHistorial?->estado?->codigo === Estado::EN_REVISION
            && $this->ultimoHistorial->usuario_id === $this->estudiante->usuario_id;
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
     * - una aprobada en ese mismo periodo;
     * - una aprobada para el título final (titulo_intermedio = false), de cualquier
     *   periodo: con eso el estudiante terminó y no puede inscribir otra nunca más.
     * Una rechazada nunca bloquea. Una aprobada para el título intermedio de otro periodo
     * tampoco, pero la siguiente debe ser para el título final (StoreSolicitudRequest).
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
                })
                ->orWhere(function (Builder $query) {
                    $query->where('titulo_intermedio', false)->conEstado(Estado::APROBADA);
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
            ->with(['periodo', 'ultimoHistorial.estado', 'estudiante.carrera'])
            ->latest('id')
            ->first();
    }

    /**
     * La solicitud aprobada para el título intermedio, si el estudiante tiene una.
     * Con ella, la siguiente inscripción solo puede ser para el título final.
     */
    public static function intermedioAprobadoDe(Estudiante $estudiante): ?self
    {
        return static::where('estudiante_id', $estudiante->id)
            ->where('titulo_intermedio', true)
            ->conEstado(Estado::APROBADA)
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

        if ($estado->codigo === Estado::APROBADA && ! $this->titulo_intermedio) {
            $titulo = $this->estudiante->carrera->otorga_titulo_intermedio ? ' para el título final' : '';

            return [
                'titulo' => 'Tu práctica ya fue aprobada',
                'mensaje' => "Tu solicitud N.º {$this->folio}{$titulo} ya fue aprobada en el periodo {$this->periodo->nombre}. "
                    .'No puedes inscribir otra práctica. Si crees que es un error, contacta a coordinación académica.',
            ];
        }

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
