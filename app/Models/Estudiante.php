<?php

namespace App\Models;

use Database\Factories\EstudianteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ficha académica del usuario que es estudiante (1 a 1 con usuarios).
 * Se crea en el segundo paso del registro ("Completar perfil"), o básica (RUT, carrera,
 * sin datos de contacto) cuando Coordinación sube la lista de estudiantes del Taller
 * (HU-05, App\Actions\InscribirDeOficio): el estudiante la completa al entrar.
 */
class Estudiante extends Model
{
    /** @use HasFactory<EstudianteFactory> */
    use HasFactory;

    protected $table = 'estudiantes';

    /** Datos que pide «Completar perfil» y que una ficha básica todavía no tiene. */
    public const DATOS_DEL_PERFIL = ['telefono', 'direccion', 'comuna_id', 'anio_ingreso'];

    protected $fillable = [
        'usuario_id',
        'carrera_id',
        'rut',
        'telefono',
        'direccion',
        'comuna_id',
        'anio_ingreso',
        'trabaja_en_area',
    ];

    protected function casts(): array
    {
        return [
            'anio_ingreso' => 'integer',
            'trabaja_en_area' => 'boolean',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function carrera(): BelongsTo
    {
        return $this->belongsTo(Carrera::class, 'carrera_id');
    }

    public function comuna(): BelongsTo
    {
        return $this->belongsTo(Comuna::class, 'comuna_id');
    }

    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'estudiante_id');
    }

    /** Con todos sus datos. Una ficha básica (de la lista del Taller) no lo está hasta que el estudiante la completa. */
    public function perfilCompleto(): bool
    {
        foreach (self::DATOS_DEL_PERFIL as $campo) {
            if ($this->{$campo} === null || $this->{$campo} === '') {
                return false;
            }
        }

        return true;
    }

    /** «Calle 123, Comuna», o null si el estudiante todavía no completa su perfil. */
    public function domicilio(): ?string
    {
        if (blank($this->direccion) || $this->comuna_id === null) {
            return null;
        }

        return $this->direccion.', '.$this->comuna->nombre;
    }

    /**
     * La solicitud aprobada con la que cursa el Taller de Integración: la del periodo más
     * reciente. Su modalidad dice si lo cursa en equipo (Clínica) o en forma individual.
     */
    public function solicitudParaTaller(): ?Solicitud
    {
        return $this->solicitudes()
            ->conEstado(Estado::APROBADA)
            ->join('periodos_academicos', 'periodos_academicos.id', '=', 'solicitudes.periodo_id')
            ->orderByDesc('periodos_academicos.fecha_inicio')
            ->orderByDesc('solicitudes.id')
            ->select('solicitudes.*')
            ->with(['modalidad', 'periodo', 'inscrito.grupo'])
            ->first();
    }
}
