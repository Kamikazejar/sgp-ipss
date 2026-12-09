<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sección del Taller de Integración (el «51» de «T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL»)
 * de los estudiantes que lo cursan en forma individual (HU-01 E2, HU-02 E2), y de una vez para
 * todos los que todavía no tienen. La de un equipo se asigna con ConformarEquipos::asignarSeccion.
 *
 * Como la de los equipos, se puede cambiar también con el periodo terminado. Cada cambio queda
 * en la bitácora (asignar_seccion). Los errores van en la clave «equipo», como en ConformarEquipos.
 */
class AsignarSeccionTaller
{
    public function __construct(private readonly ConformarEquipos $equipos) {}

    /** La sección de un estudiante individual (null la quita). Crea su inscripción en el Taller si no la tenía. */
    public function aIndividual(Solicitud $solicitud, ?string $seccion): void
    {
        if ($solicitud->estado_actual?->codigo !== Estado::APROBADA || $solicitud->modalidad->tallerEsGrupal()) {
            throw ValidationException::withMessages([
                ConformarEquipos::ERROR => 'Aquí se asigna la sección a quienes cursan el Taller en forma individual, con la práctica aprobada. '
                    .'La de la Clínica Tecnológica se asigna a su equipo.',
            ]);
        }

        DB::transaction(function () use ($solicitud, $seccion) {
            $inscrito = Inscrito::deSolicitud($solicitud);
            $antes = $inscrito->seccion;

            $inscrito->update(['seccion' => $seccion]);

            BitacoraAuditoria::registrar('asignar_seccion', $solicitud, [
                'estudiante' => $solicitud->estudiante->usuario->nombre_completo,
                'solicitud' => $solicitud->folio,
                'periodo' => $solicitud->periodo->nombre,
                'taller' => 'individual',
                'antes' => $antes,
                'despues' => $seccion,
            ]);
        });
    }

    /**
     * La misma sección para los equipos y los estudiantes individuales de ese periodo y carrera
     * que todavía no tienen. No toca a quienes ya tienen una, ni a los equipos cuyos integrantes
     * tienen secciones distintas (los devuelve en «distintas»), ni a los estudiantes de la Clínica
     * sin equipo: al entrar a uno, toman la sección del equipo.
     *
     * @return array{equipos: int, integrantes: int, individuales: int, distintas: list<string>}
     */
    public function aTodosSinSeccion(PeriodoAcademico $periodo, int $carreraId, string $seccion): array
    {
        return DB::transaction(function () use ($periodo, $carreraId, $seccion) {
            $resultado = ['equipos' => 0, 'integrantes' => 0, 'individuales' => 0, 'distintas' => []];

            $grupos = GrupoTrabajo::de($periodo, $carreraId)->with('integrantes')->enOrden()->get();

            foreach ($grupos as $grupo) {
                $secciones = $grupo->integrantes->pluck('seccion')->filter(fn (?string $actual) => $actual !== null && $actual !== '');

                if ($secciones->isEmpty()) {
                    $this->equipos->asignarSeccion($grupo, $seccion);
                    $resultado['equipos']++;
                    $resultado['integrantes'] += $grupo->integrantes->count();
                } elseif ($secciones->count() < $grupo->integrantes->count() || $secciones->uniqueStrict()->count() > 1) {
                    $resultado['distintas'][] = $grupo->nombre;
                }
            }

            $individuales = Solicitud::individualesDelTaller($periodo, $carreraId)
                ->with(['estudiante.usuario', 'modalidad', 'periodo', 'inscrito', 'ultimoHistorial.estado'])
                ->get();

            foreach ($individuales as $solicitud) {
                if ($solicitud->inscrito?->seccion === null || $solicitud->inscrito->seccion === '') {
                    $this->aIndividual($solicitud, $seccion);
                    $resultado['individuales']++;
                }
            }

            return $resultado;
        });
    }
}
