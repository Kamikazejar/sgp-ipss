<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PeriodoAcademico extends Model
{
    protected $table = 'periodos_academicos';

    /** El año académico tiene tres trimestres. */
    public const TRIMESTRES = [1, 2, 3];

    /** Fechas que se editan en «Periodos», en el orden en que ocurren. */
    public const FECHAS = [
        'apertura_inscripcion' => 'Apertura de la inscripción',
        'cierre_inscripcion' => 'Cierre de la inscripción',
        'fecha_inicio' => 'Inicio del trimestre',
        'fecha_fin' => 'Fin del trimestre',
    ];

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
     * INSCRIPCION_ABIERTA_DEMO, si ninguno está en fecha, el periodo activo, pero solo
     * mientras su trimestre no termine: una inscripción nunca cae en un periodo terminado
     * (ahí la Clínica aprobada ya no podría formar su equipo).
     */
    public static function conInscripcionAbiertaHoy(): ?self
    {
        $periodo = static::conInscripcionAbierta()->orderBy('cierre_inscripcion')->first();

        if ($periodo || ! static::inscripcionAbiertaDemo()) {
            return $periodo;
        }

        return static::where('activo', true)
            ->whereDate('fecha_fin', '>=', now()->toDateString())
            ->latest('fecha_inicio')
            ->first();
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

    /** Si el trimestre ya terminó (desde el día siguiente a su fin). */
    public function terminado(): bool
    {
        return $this->fecha_fin->lt(now()->startOfDay());
    }

    /**
     * Si los estudiantes de la Clínica Tecnológica todavía forman solos sus equipos: hasta el
     * cierre de la inscripción, inclusive. Después, Coordinación ubica a quienes quedaron sin
     * equipo (App\Actions\ConformarEquipos::repartir). En la demostración local con
     * INSCRIPCION_ABIERTA_DEMO, también el periodo que recibe las inscripciones.
     */
    public function equiposAbiertosAEstudiantes(): bool
    {
        return now()->startOfDay()->lte($this->cierre_inscripcion)
            || (static::inscripcionAbiertaDemo() && static::conInscripcionAbiertaHoy()?->is($this));
    }

    /**
     * El plazo de los estudiantes para formar sus equipos, para mostrarlo: «hasta el 25/09/2026,
     * cierre de la inscripción». Null si la fecha ya pasó (en la demostración, la inscripción
     * sigue abierta después de esa fecha).
     */
    public function plazoDeEquipos(): ?string
    {
        return now()->startOfDay()->lte($this->cierre_inscripcion)
            ? 'hasta el '.$this->cierre_inscripcion->format('d/m/Y').', cierre de la inscripción'
            : null;
    }

    /**
     * Si Coordinación ya puede repartir automáticamente a los estudiantes sin equipo: cuando los
     * estudiantes ya no pueden formarlos solos y antes de que termine el trimestre. En la
     * demostración local, en cualquier momento (ahí la inscripción no cierra).
     */
    public function permiteRepartirEquipos(): bool
    {
        return ! $this->terminado() && (static::inscripcionAbiertaDemo() || ! $this->equiposAbiertosAEstudiantes());
    }

    /**
     * Si la fecha guardada ya se cumplió y no se puede cambiar en «Periodos» (salvo el
     * administrador, que corrige errores). Una apertura o un inicio, desde ese mismo día (la
     * inscripción o el trimestre ya empezó); un cierre o un fin, desde el día siguiente
     * (mientras dura ese día, todavía se puede alargar).
     */
    public function fechaCumplida(string $campo): bool
    {
        $fecha = $this->getOriginal($campo);

        if (! $this->exists || ! $fecha) {
            return false;
        }

        $hoy = now()->startOfDay();

        return in_array($campo, ['apertura_inscripcion', 'fecha_inicio'], true) ? $fecha->lte($hoy) : $fecha->lt($hoy);
    }

    /**
     * Años en que Dirección y Coordinación pueden crear un periodo: el actual y el siguiente
     * (el T1 del año siguiente se crea en diciembre, cuando abre su inscripción). No se
     * programan periodos años antes; el administrador sí puede, desde el año actual.
     *
     * @return list<int>
     */
    public static function aniosParaCrear(): array
    {
        return [now()->year, now()->year + 1];
    }

    /**
     * Por qué no se puede eliminar (null: se puede). Las solicitudes y los grupos de la Clínica
     * apuntan a su periodo, y la base de datos no deja borrar uno que se use.
     */
    public function motivoParaNoEliminar(): ?string
    {
        $solicitudes = $this->solicitudes()->count();

        return match (true) {
            $solicitudes > 0 => 'tiene '.$solicitudes.' '.($solicitudes === 1 ? 'solicitud' : 'solicitudes'),
            DB::table('grupos_trabajo')->where('periodo_id', $this->id)->exists() => 'tiene grupos de la Clínica Tecnológica',
            default => null,
        };
    }

    /** @return list<string> Las fechas que todavía se pueden cambiar (vacío: el periodo terminó). */
    public function fechasEditables(): array
    {
        return array_values(array_filter(array_keys(self::FECHAS), fn (string $campo) => ! $this->fechaCumplida($campo)));
    }

    /**
     * Desde cuándo se envía el recordatorio de subir el RTM final a EVA a las convalidaciones
     * aprobadas (HU-02 E2): el inicio del trimestre, a las 08:00. Se calcula con la fecha que
     * tenga el periodo en ese momento, así que si alguien la cambia, el recordatorio la sigue.
     */
    public function recordatorioRtmDesde(): Carbon
    {
        return $this->fecha_inicio->copy()->setTime(8, 0);
    }

    /**
     * Dónde va el periodo hoy, para la lista de «Periodos»: código (clase del distintivo) y texto.
     *
     * @return array{0: string, 1: string}
     */
    public function estadoHoy(): array
    {
        $hoy = now()->startOfDay();

        return match (true) {
            $hoy->lt($this->apertura_inscripcion) => ['proximo', 'Próximo'],
            $hoy->lte($this->cierre_inscripcion) => ['inscripcion', 'Inscripción abierta'],
            $hoy->lt($this->fecha_inicio) => ['por-iniciar', 'Inscripción cerrada, por iniciar'],
            $hoy->lte($this->fecha_fin) => ['en-curso', 'En curso'],
            default => ['terminado', 'Terminado'],
        };
    }

    /**
     * Nombre corto, como en el formulario institucional: "T3-2026".
     */
    protected function nombre(): Attribute
    {
        return Attribute::get(fn () => 'T'.$this->trimestre.'-'.$this->anio);
    }
}
