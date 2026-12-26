<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Inscripción de un estudiante en el Taller de Integración: una por solicitud aprobada.
 * Por ahora se crea cuando el estudiante de la Clínica Tecnológica entra a un equipo, o cuando
 * Coordinación o Dirección asignan la sección a quien cursa el Taller en forma individual
 * (App\Actions\AsignarSeccionTaller; grupo_id queda vacío). La sección está vacía hasta entonces.
 */
class Inscrito extends Model
{
    protected $table = 'inscritos';

    /** Nombre de la asignatura, como aparece en «T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL». */
    public const ASIGNATURA = 'TALLER DE INTEGRACIÓN PROFESIONAL';

    protected $fillable = [
        'solicitud_id',
        'grupo_id',
        'seccion',
    ];

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'solicitud_id');
    }

    public function grupo(): BelongsTo
    {
        return $this->belongsTo(GrupoTrabajo::class, 'grupo_id');
    }

    public static function deSolicitud(Solicitud $solicitud): self
    {
        return static::firstOrCreate(['solicitud_id' => $solicitud->id]);
    }

    /**
     * Código de la asignatura con la sección: «T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL».
     * Sin sección todavía, null.
     */
    public static function asignatura(PeriodoAcademico $periodo, ?string $seccion): ?string
    {
        if ($seccion === null || $seccion === '') {
            return null;
        }

        return 'T'.$periodo->trimestre.'-'.substr((string) $periodo->anio, -2).'-('.$seccion.')-'.self::ASIGNATURA;
    }
}
