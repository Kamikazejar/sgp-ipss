<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Equipo de la Clínica Tecnológica en el Taller de Integración (HU-03 E2, RF_13).
 * Lo forman los estudiantes (crean uno o se unen a uno con cupo) y lo confirma
 * Coordinación o Dirección; confirmado, ya no cambia salvo que lo reabran.
 * Es de un periodo y una carrera; el nombre lo da el sistema: «Grupo 1», «Grupo 2»…
 */
class GrupoTrabajo extends Model
{
    protected $table = 'grupos_trabajo';

    public const EN_FORMACION = 'en_formacion';

    public const CONFIRMADO = 'confirmado';

    /**
     * Integrantes que pide HU-03 E2. Solo para que nadie quede solo, Coordinación puede sumar
     * un 4.º como excepción (App\Actions\ConformarEquipos::motivoSinExcepcion).
     */
    public const MIN_INTEGRANTES = 2;

    public const MAX_INTEGRANTES = 3;

    protected $fillable = [
        'periodo_id',
        'carrera_id',
        'nombre',
        'estado',
    ];

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(PeriodoAcademico::class, 'periodo_id');
    }

    public function carrera(): BelongsTo
    {
        return $this->belongsTo(Carrera::class, 'carrera_id');
    }

    /** Inscritos del equipo, cada uno con su solicitud y su estudiante. */
    public function integrantes(): HasMany
    {
        return $this->hasMany(Inscrito::class, 'grupo_id')->orderBy('id');
    }

    public function scopeDe(Builder $query, PeriodoAcademico $periodo, int $carreraId): Builder
    {
        return $query->where('periodo_id', $periodo->id)->where('carrera_id', $carreraId);
    }

    /** Ordena «Grupo 2» antes que «Grupo 10». */
    public function scopeEnOrden(Builder $query): Builder
    {
        return $query->orderByRaw('LENGTH(nombre)')->orderBy('nombre');
    }

    public function estaConfirmado(): bool
    {
        return $this->estado === self::CONFIRMADO;
    }

    public function estadoTexto(): string
    {
        return $this->estaConfirmado() ? 'Confirmado' : 'En formación';
    }

    /** Con los integrantes contados (withCount) o cargados. */
    public function cantidadIntegrantes(): int
    {
        return $this->integrantes_count ?? $this->integrantes->count();
    }

    public function tieneCupo(): bool
    {
        return $this->cantidadIntegrantes() < self::MAX_INTEGRANTES;
    }

    /**
     * La sección que comparten todos sus integrantes (null si no tiene o si difieren).
     * La asigna Coordinación o Dirección para todo el equipo.
     */
    public function seccionComun(): ?string
    {
        $secciones = $this->integrantes->pluck('seccion')->unique();

        return $secciones->count() === 1 ? $secciones->first() : null;
    }

    /**
     * El nombre del próximo equipo de ese periodo y carrera: el primer «Grupo N» libre
     * (si se disolvió el Grupo 2, el siguiente vuelve a ser el Grupo 2).
     */
    public static function siguienteNombre(PeriodoAcademico $periodo, int $carreraId): string
    {
        $usados = static::de($periodo, $carreraId)->pluck('nombre')
            ->map(fn (string $nombre) => (int) preg_replace('/\D/', '', $nombre))
            ->flip();

        $numero = 1;

        while ($usados->has($numero)) {
            $numero++;
        }

        return 'Grupo '.$numero;
    }
}
