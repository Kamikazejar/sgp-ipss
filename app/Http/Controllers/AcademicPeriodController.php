<?php

namespace App\Http\Controllers;

use App\Http\Requests\PeriodoAcademicoRequest;
use App\Models\BitacoraAuditoria;
use App\Models\PeriodoAcademico;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
 * lo llevan en su folio («2026-T3-00010»). Cada cambio queda en la bitácora. Las reglas de
 * las fechas están en PeriodoAcademicoRequest.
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

    public function store(PeriodoAcademicoRequest $request): RedirectResponse
    {
        $datos = $request->validated();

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

    public function update(PeriodoAcademicoRequest $request, PeriodoAcademico $periodo): RedirectResponse
    {
        $periodo->fill($request->validated());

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
}
