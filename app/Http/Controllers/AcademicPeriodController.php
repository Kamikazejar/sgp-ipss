<?php

namespace App\Http\Controllers;

use App\Models\BitacoraAuditoria;
use App\Models\PeriodoAcademico;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Periodos académicos: los crea y les cambia las fechas quien tenga la casilla
 * "periodos.gestionar" (de inicio, Dirección y Coordinación) y el administrador. Son los
 * mismos para todas las carreras.
 *
 * Cada periodo tiene dos rangos: la inscripción (cuándo se envían solicitudes; la solicitud
 * se asocia al periodo con la inscripción abierta, ver PeriodoAcademico::conInscripcionAbierta)
 * y el trimestre académico (la clínica usa sus fechas). La inscripción cierra antes de que
 * empiece el trimestre, y dos periodos no pueden cruzarse: si no, una solicitud nueva no
 * sabría a qué periodo va.
 *
 * Las fechas que ya pasaron no se cambian (PeriodoAcademico::fechaCumplida) y ninguna fecha
 * nueva puede quedar en el pasado: no se crean periodos hacia atrás. El administrador sí
 * corrige cualquier fecha al editar, y es el único que elimina un periodo, si nadie lo usa.
 * El año y el trimestre no cambian después de crear el periodo: las solicitudes ya enviadas
 * lo llevan en su folio («2026-T3-00010»). Cada cambio queda en la bitácora.
 */
class AcademicPeriodController extends Controller
{
    public function index(): View
    {
        return view('periodos.index', [
            'periodos' => PeriodoAcademico::withCount('solicitudes')->orderByDesc('fecha_inicio')->get(),
            'inscripcionDemo' => PeriodoAcademico::inscripcionAbiertaDemo(),
        ]);
    }

    public function create(): View
    {
        // Se propone el trimestre que sigue al último creado.
        $ultimo = PeriodoAcademico::orderByDesc('anio')->orderByDesc('trimestre')->first();

        $siguiente = match (true) {
            ! $ultimo => ['anio' => now()->year, 'trimestre' => 1],
            $ultimo->trimestre < max(PeriodoAcademico::TRIMESTRES) => ['anio' => $ultimo->anio, 'trimestre' => $ultimo->trimestre + 1],
            default => ['anio' => $ultimo->anio + 1, 'trimestre' => min(PeriodoAcademico::TRIMESTRES)],
        };

        return view('periodos.formulario', ['periodo' => new PeriodoAcademico($siguiente)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $this->validar($request);

        $periodo = DB::transaction(function () use ($datos) {
            $periodo = PeriodoAcademico::create($datos + ['activo' => false]);

            BitacoraAuditoria::registrar('crear_periodo', $periodo, ['periodo' => $periodo->nombre] + collect(PeriodoAcademico::FECHAS)
                ->map(fn ($etiqueta, string $campo) => $periodo->{$campo}->toDateString())
                ->all());

            return $periodo;
        });

        return redirect()->route('staff.periods.index')->with('periodos_resultado', [
            'titulo' => "Periodo {$periodo->nombre} creado.",
            'detalle' => [
                'Inscripción de solicitudes: del '.$periodo->apertura_inscripcion->format('d/m/Y').' al '.$periodo->cierre_inscripcion->format('d/m/Y').'.',
                'Trimestre académico: del '.$periodo->fecha_inicio->format('d/m/Y').' al '.$periodo->fecha_fin->format('d/m/Y').'.',
            ],
        ]);
    }

    public function edit(PeriodoAcademico $periodo): View
    {
        return view('periodos.formulario', ['periodo' => $periodo->loadCount('solicitudes')]);
    }

    public function update(Request $request, PeriodoAcademico $periodo): RedirectResponse
    {
        $periodo->fill($this->validar($request, $periodo));

        $cambios = collect(PeriodoAcademico::FECHAS)
            ->filter(fn ($etiqueta, string $campo) => $periodo->isDirty($campo))
            ->map(fn ($etiqueta, string $campo) => [
                'antes' => $periodo->getOriginal($campo)->toDateString(),
                'despues' => $periodo->{$campo}->toDateString(),
            ]);

        if ($cambios->isEmpty()) {
            return redirect()->route('staff.periods.index')->with('periodos_resultado', [
                'titulo' => "No había cambios en las fechas del periodo {$periodo->nombre}.",
                'detalle' => [],
            ]);
        }

        DB::transaction(function () use ($periodo, $cambios) {
            $periodo->save();

            BitacoraAuditoria::registrar('editar_periodo', $periodo, ['periodo' => $periodo->nombre, ...$cambios->all()]);
        });

        $detalle = $cambios->map(fn (array $cambio, string $campo) => PeriodoAcademico::FECHAS[$campo].': '
            .Carbon::parse($cambio['antes'])->format('d/m/Y').' → '.Carbon::parse($cambio['despues'])->format('d/m/Y').'.')
            ->values()->all();

        // El recordatorio del RTM final se calcula con el inicio que tenga el periodo (EnviarRecordatoriosRtm).
        if ($cambios->has('fecha_inicio')) {
            $detalle[] = 'Los recordatorios del RTM final que aún no se envían saldrán el nuevo inicio del trimestre, el '
                .$periodo->fecha_inicio->format('d/m/Y').' a las '.$periodo->recordatorioRtmDesde()->format('H:i').'.';
        }

        return redirect()->route('staff.periods.index')->with('periodos_resultado', [
            'titulo' => "Fechas del periodo {$periodo->nombre} actualizadas.",
            'detalle' => $detalle,
        ]);
    }

    /**
     * Solo el administrador, y solo un periodo que nadie usa (sin solicitudes ni grupos): por
     * ejemplo, uno creado por error. Queda en la bitácora con sus fechas.
     */
    public function destroy(PeriodoAcademico $periodo): RedirectResponse
    {
        if ($motivo = $periodo->motivoParaNoEliminar()) {
            return redirect()->route('staff.periods.edit', $periodo)
                ->withErrors(['eliminar' => "No se puede eliminar el periodo {$periodo->nombre}: {$motivo}."]);
        }

        DB::transaction(function () use ($periodo) {
            BitacoraAuditoria::registrar('eliminar_periodo', $periodo, ['periodo' => $periodo->nombre] + collect(PeriodoAcademico::FECHAS)
                ->map(fn ($etiqueta, string $campo) => $periodo->{$campo}->toDateString())
                ->all());

            $periodo->delete();
        });

        return redirect()->route('staff.periods.index')->with('periodos_resultado', [
            'titulo' => "Periodo {$periodo->nombre} eliminado.",
            'detalle' => [],
        ]);
    }

    /**
     * Las fechas en orden (apertura ≤ cierre < inicio < fin) y sin cruzarse con otro periodo.
     * Las que ya se cumplieron (PeriodoAcademico::fechaCumplida) quedan como están, aunque el
     * formulario traiga otra; las demás no pueden quedar en el pasado, así que tampoco se crean
     * periodos hacia atrás. El trimestre cae en el año del periodo. Al crear, también el año
     * (el actual o el siguiente; el administrador, cualquiera desde el actual) y el trimestre,
     * que no pueden repetirse.
     */
    private function validar(Request $request, ?PeriodoAcademico $periodo = null): array
    {
        // El administrador corrige errores: al editar, cambia cualquier fecha, también las que ya
        // pasaron (queda en la bitácora). Al crear, las reglas son las mismas para todos.
        $corrige = $periodo && $request->user()->esAdministrador();

        $fijas = $periodo && ! $corrige ? array_values(array_diff(array_keys(PeriodoAcademico::FECHAS), $periodo->fechasEditables())) : [];

        $request->merge(collect($fijas)->mapWithKeys(fn (string $campo) => [$campo => $periodo->{$campo}->toDateString()])->all());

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
                ...($corrige || in_array($campo, $fijas, true) ? [] : [$this->noPasada($etiqueta)]),
                ...$orden[$campo],
            ];
        }

        $mensajes = [
            'cierre_inscripcion.after_or_equal' => 'El cierre de la inscripción no puede ser antes de su apertura.',
            'fecha_inicio.after' => 'La inscripción debe cerrar antes de que empiece el trimestre: el inicio del trimestre tiene que ser posterior al cierre de la inscripción.',
            'fecha_fin.after' => 'El fin del trimestre tiene que ser posterior a su inicio.',
        ];

        foreach (PeriodoAcademico::FECHAS as $campo => $etiqueta) {
            $mensajes["{$campo}.required"] = "Indica la fecha: {$etiqueta}.";
            $mensajes["{$campo}.date_format"] = "La fecha «{$etiqueta}» no es válida.";
        }

        if (! $periodo) {
            // Dirección y Coordinación: el año actual o el siguiente; el administrador, cualquiera desde el actual.
            $aniosPermitidos = $request->user()->esAdministrador() ? ['max:2100'] : [Rule::in(PeriodoAcademico::aniosParaCrear())];

            $reglas['anio'] = ['bail', 'required', 'integer', 'min:'.now()->year, ...$aniosPermitidos];
            $reglas['trimestre'] = [
                'required', 'integer', Rule::in(PeriodoAcademico::TRIMESTRES),
                Rule::unique('periodos_academicos')->where('anio', $request->integer('anio')),
            ];

            // Los mensajes con * van después de los específicos: Laravel usa el primero que calza.
            $mensajes += [
                'anio.required' => 'Indica el año.',
                'anio.min' => 'No se crean periodos de años anteriores: el año debe ser '.now()->year.' o posterior.',
                'anio.in' => 'Puedes crear periodos de este año o del siguiente ('.implode(' o ', PeriodoAcademico::aniosParaCrear())
                    .'): para uno más adelante, pídeselo al administrador.',
                'anio.*' => 'El año no es válido.',
                'trimestre.required' => 'Elige el trimestre.',
                'trimestre.unique' => 'El periodo T'.$request->integer('trimestre').'-'.$request->integer('anio')
                    .' ya existe: cambia sus fechas desde la lista de periodos.',
                'trimestre.*' => 'El trimestre debe ser 1, 2 o 3.',
            ];
        }

        $datos = $request->validate($reglas, $mensajes);

        $otros = fn (): Builder => PeriodoAcademico::query()->when($periodo, fn (Builder $consulta) => $consulta->whereKeyNot($periodo->getKey()));
        $seCruza = fn (string $desde, string $hasta) => $otros()
            ->whereDate($desde, '<=', $datos[$hasta])
            ->whereDate($hasta, '>=', $datos[$desde])
            ->orderBy('fecha_inicio')
            ->first();

        $errores = [];

        // El trimestre cae en el año del periodo (el T1-2027, en 2027; su inscripción puede abrir
        // en diciembre de 2026): así las fechas tampoco programan un periodo años adelante.
        $anio = $periodo ? $periodo->anio : (int) $datos['anio'];
        $nombre = $periodo ? $periodo->nombre : 'T'.$datos['trimestre'].'-'.$anio;

        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            if (Carbon::createFromFormat('!Y-m-d', $datos[$campo])->year !== $anio) {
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

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }

        return $datos;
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
