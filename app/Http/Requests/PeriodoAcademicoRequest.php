<?php

namespace App\Http\Requests;

use App\Models\PeriodoAcademico;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Crear un periodo académico (store) o cambiar sus fechas (update, con el periodo en la ruta).
 *
 * Las fechas van en orden (apertura ≤ cierre < inicio < fin) y sin cruzarse con otro periodo.
 * Las que ya se cumplieron (PeriodoAcademico::fechaCumplida) quedan como están, aunque el
 * formulario traiga otra; las demás no pueden quedar en el pasado, así que tampoco se crean
 * periodos hacia atrás. El trimestre cae en el año del periodo. Al crear, también el año
 * (el actual o el siguiente; el administrador, cualquiera desde el actual) y el trimestre,
 * que no pueden repetirse.
 */
class PeriodoAcademicoRequest extends FormRequest
{
    /** @var list<string>|null */
    private ?array $fijas = null;

    public function authorize(): bool
    {
        return true; // La ruta ya exige la casilla periodos.gestionar.
    }

    /** El periodo que se edita; null al crear. */
    public function periodo(): ?PeriodoAcademico
    {
        return $this->route('periodo');
    }

    /**
     * El administrador corrige errores: al editar, cambia cualquier fecha, también las que ya
     * pasaron (queda en la bitácora). Al crear, las reglas son las mismas para todos.
     */
    private function corrige(): bool
    {
        return $this->periodo() !== null && $this->user()->esAdministrador();
    }

    /**
     * Las fechas que ya no cambian.
     *
     * @return list<string>
     */
    private function fijas(): array
    {
        $periodo = $this->periodo();

        return $this->fijas ??= $periodo && ! $this->corrige()
            ? array_values(array_diff(array_keys(PeriodoAcademico::FECHAS), $periodo->fechasEditables()))
            : [];
    }

    /** Las fechas fijas se validan con su valor guardado, no con el que traiga el formulario. */
    protected function prepareForValidation(): void
    {
        $this->merge(collect($this->fijas())
            ->mapWithKeys(fn (string $campo) => [$campo => $this->periodo()->{$campo}->toDateString()])
            ->all());
    }

    public function rules(): array
    {
        $orden = [
            'apertura_inscripcion' => [],
            'cierre_inscripcion' => ['after_or_equal:apertura_inscripcion'],
            'fecha_inicio' => ['after:cierre_inscripcion'],
            'fecha_fin' => ['after:fecha_inicio'],
        ];

        $reglas = [];

        foreach (PeriodoAcademico::FECHAS as $campo => $etiqueta) {
            $reglas[$campo] = [
                'bail', 'required', 'date_format:Y-m-d',
                ...($this->corrige() || in_array($campo, $this->fijas(), true) ? [] : [$this->noPasada($etiqueta)]),
                ...$orden[$campo],
            ];
        }

        if (! $this->periodo()) {
            // Dirección y Coordinación: el año actual o el siguiente; el administrador, cualquiera desde el actual.
            $aniosPermitidos = $this->user()->esAdministrador() ? ['max:2100'] : [Rule::in(PeriodoAcademico::aniosParaCrear())];

            $reglas['anio'] = ['bail', 'required', 'integer', 'min:'.now()->year, ...$aniosPermitidos];
            $reglas['trimestre'] = [
                'required', 'integer', Rule::in(PeriodoAcademico::TRIMESTRES),
                Rule::unique('periodos_academicos')->where('anio', $this->integer('anio')),
            ];
        }

        return $reglas;
    }

    public function messages(): array
    {
        $mensajes = [
            'cierre_inscripcion.after_or_equal' => 'El cierre de la inscripción no puede ser antes de su apertura.',
            'fecha_inicio.after' => 'La inscripción debe cerrar antes de que empiece el trimestre: el inicio del trimestre tiene que ser posterior al cierre de la inscripción.',
            'fecha_fin.after' => 'El fin del trimestre tiene que ser posterior a su inicio.',
        ];

        foreach (PeriodoAcademico::FECHAS as $campo => $etiqueta) {
            $mensajes["{$campo}.required"] = "Indica la fecha: {$etiqueta}.";
            $mensajes["{$campo}.date_format"] = "La fecha «{$etiqueta}» no es válida.";
        }

        if (! $this->periodo()) {
            // Los mensajes con * van después de los específicos: Laravel usa el primero que calza.
            $mensajes += [
                'anio.required' => 'Indica el año.',
                'anio.min' => 'No se crean periodos de años anteriores: el año debe ser '.now()->year.' o posterior.',
                'anio.in' => 'Puedes crear periodos de este año o del siguiente ('.implode(' o ', PeriodoAcademico::aniosParaCrear())
                    .'): para uno más adelante, pídeselo al administrador.',
                'anio.*' => 'El año no es válido.',
                'trimestre.required' => 'Elige el trimestre.',
                'trimestre.unique' => 'El periodo T'.$this->integer('trimestre').'-'.$this->integer('anio')
                    .' ya existe: cambia sus fechas desde la lista de periodos.',
                'trimestre.*' => 'El trimestre debe ser 1, 2 o 3.',
            ];
        }

        return $mensajes;
    }

    /**
     * Pasadas las reglas: el trimestre cae en el año del periodo (el T1-2027, en 2027; su
     * inscripción puede abrir en diciembre de 2026), así las fechas tampoco programan un periodo
     * años adelante. Y ni la inscripción ni el trimestre se cruzan con los de otro periodo: si
     * no, una solicitud nueva no sabría a qué periodo va.
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $periodo = $this->periodo();
                $otros = fn (): Builder => PeriodoAcademico::query()->when($periodo, fn (Builder $consulta) => $consulta->whereKeyNot($periodo->getKey()));
                $seCruza = fn (string $desde, string $hasta) => $otros()
                    ->whereDate($desde, '<=', $this->input($hasta))
                    ->whereDate($hasta, '>=', $this->input($desde))
                    ->orderBy('fecha_inicio')
                    ->first();

                $errores = [];

                $anio = $periodo ? $periodo->anio : (int) $this->input('anio');
                $nombre = $periodo ? $periodo->nombre : 'T'.$this->input('trimestre').'-'.$anio;

                foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
                    if (Carbon::createFromFormat('!Y-m-d', $this->input($campo))->year !== $anio) {
                        $errores[$campo] = "El trimestre del periodo {$nombre} debe empezar y terminar en {$anio}.";
                    }
                }

                if ($otro = $seCruza('apertura_inscripcion', 'cierre_inscripcion')) {
                    $errores['cierre_inscripcion'] = "La inscripción se cruza con la del periodo {$otro->nombre} (del "
                        .$otro->apertura_inscripcion->format('d/m/Y').' al '.$otro->cierre_inscripcion->format('d/m/Y')
                        .'): no se sabría a qué periodo va una solicitud nueva.';
                }

                if ($otro = $seCruza('fecha_inicio', 'fecha_fin')) {
                    $errores['fecha_fin'] ??= "El trimestre se cruza con el del periodo {$otro->nombre} (del "
                        .$otro->fecha_inicio->format('d/m/Y').' al '.$otro->fecha_fin->format('d/m/Y').').';
                }

                foreach ($errores as $campo => $mensaje) {
                    $validator->errors()->add($campo, $mensaje);
                }
            },
        ];
    }

    /** Una fecha que se escribe no puede quedar antes de hoy. */
    private function noPasada(string $etiqueta): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falla) use ($etiqueta) {
            if (Carbon::createFromFormat('!Y-m-d', $valor)->lt(now()->startOfDay())) {
                $falla("La fecha «{$etiqueta}» no puede ser anterior a hoy.");
            }
        };
    }
}
