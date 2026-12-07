<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PeriodoAcademico extends Model
{
    protected $table = 'periodos_academicos';

    protected $fillable = [
        'anio',
        'trimestre',
        'fecha_inicio',
        'fecha_fin',
        'apertura_inscripcion',
        'cierre_inscripcion',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'trimestre' => 'integer',
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'apertura_inscripcion' => 'date',
            'cierre_inscripcion' => 'date',
            'activo' => 'boolean',
        ];
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'periodo_id');
    }

    /**
     * Periodos cuya ventana de inscripción incluye hoy. La solicitud se asocia a ese
     * periodo (no al periodo activo), según lo definido para el proceso.
     */
    public function scopeConInscripcionAbierta(Builder $query): Builder
    {
        $hoy = now()->toDateString();

        return $query->whereDate('apertura_inscripcion', '<=', $hoy)
            ->whereDate('cierre_inscripcion', '>=', $hoy);
    }

    /**
     * El periodo que recibe inscripciones hoy. En la demostración local con
     * INSCRIPCION_ABIERTA_DEMO, si ninguno está en fecha, el periodo activo.
     */
    public static function conInscripcionAbiertaHoy(): ?self
    {
        $periodo = static::conInscripcionAbierta()->orderBy('cierre_inscripcion')->first();

        if ($periodo || ! static::inscripcionAbiertaDemo()) {
            return $periodo;
        }

        return static::where('activo', true)->latest('fecha_inicio')->first();
    }

    public static function inscripcionAbiertaDemo(): bool
    {
        return config('sgp.inscripcion_abierta_demo') && app()->environment('local');
    }

    /** Si hoy está dentro de sus fechas de inscripción (no por la demostración). */
    public function inscripcionEnFecha(): bool
    {
        return now()->between($this->apertura_inscripcion->startOfDay(), $this->cierre_inscripcion->endOfDay());
    }

    /**
     * Nombre corto, como en el formulario institucional: "T3-2026".
     */
    protected function nombre(): Attribute
    {
        return Attribute::get(fn () => 'T'.$this->trimestre.'-'.$this->anio);
    }
}
