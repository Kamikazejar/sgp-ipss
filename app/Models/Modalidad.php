<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Modalidad extends Model
{
    public const CLINICA = 'clinica';

    public const CONVENCIONAL = 'convencional';

    public const EXPERIENCIA = 'convalidacion_experiencia';

    public const EMPRENDIMIENTO = 'convalidacion_emprendimiento';

    /** Las dos convalidaciones (HU-02). */
    public const CONVALIDACIONES = [self::EXPERIENCIA, self::EMPRENDIMIENTO];

    /** Cómo cursa el Taller de Integración (columna modalidad_taller): solo la Clínica, en equipo. */
    public const TALLER_GRUPAL = 'grupal';

    public const TALLER_INDIVIDUAL = 'individual';

    protected $table = 'modalidades';

    protected $fillable = [
        'codigo',
        'nombre',
        'descripcion',
        'horas_requeridas',
        'requiere_centro',
        'requiere_funciones',
        'requiere_seguro',
        'modalidad_taller',
        'activa',
    ];

    protected function casts(): array
    {
        return [
            'horas_requeridas' => 'integer',
            'requiere_centro' => 'boolean',
            'requiere_funciones' => 'boolean',
            'requiere_seguro' => 'boolean',
            'activa' => 'boolean',
        ];
    }

    /**
     * Documentos que exige la modalidad, en el orden en que se piden.
     */
    public function requisitos(): BelongsToMany
    {
        return $this->belongsToMany(TipoDocumento::class, 'modalidad_tipo_documento', 'modalidad_id', 'tipo_documento_id')
            ->withPivot('obligatorio', 'grupo_alternativo', 'orden', 'instrucciones')
            ->orderByPivot('orden')
            ->orderBy('tipos_documentos.id');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'modalidad_id');
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activa', true);
    }

    public function esClinica(): bool
    {
        return $this->codigo === self::CLINICA;
    }

    /** Si cursa el Taller de Integración en equipo (HU-03 E2) o en forma individual (HU-01 E2, HU-02 E2). */
    public function tallerEsGrupal(): bool
    {
        return $this->modalidad_taller === self::TALLER_GRUPAL;
    }

    public function esExperiencia(): bool
    {
        return $this->codigo === self::EXPERIENCIA;
    }

    public function esEmprendimiento(): bool
    {
        return $this->codigo === self::EMPRENDIMIENTO;
    }

    /** Experiencia laboral o emprendimiento: sin seguro escolar; el RTM final va a EVA. */
    public function esConvalidacion(): bool
    {
        return in_array($this->codigo, self::CONVALIDACIONES, true);
    }
}
