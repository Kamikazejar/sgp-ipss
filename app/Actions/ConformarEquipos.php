<?php

namespace App\Actions;

use App\Models\BitacoraAuditoria;
use App\Models\Estado;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Equipos de la Clínica Tecnológica en el Taller de Integración (HU-03 E2, RF_13).
 *
 * - El estudiante crea un equipo (el sistema lo nombra «Grupo N») o se une a uno en formación
 *   con cupo, de su carrera y periodo; sale mientras no esté confirmado. Todo eso, hasta el
 *   cierre de la inscripción (PeriodoAcademico::equiposAbiertosAEstudiantes).
 * - Coordinación o Dirección mueven integrantes (a otro equipo, a uno nuevo o fuera de todo
 *   equipo), confirman o reabren y asignan la sección. Cerrada la inscripción, reparten de una
 *   vez a quienes quedaron sin equipo (repartir). Solo cuando un estudiante queda solo y ningún
 *   equipo tiene cupo, lo suman a uno lleno como excepción: 4 integrantes (motivoSinExcepcion).
 * - Un equipo confirmado no cambia de integrantes: hay que reabrirlo. Uno que queda vacío se
 *   borra. Terminado el periodo, los equipos ya no cambian. Cada cambio queda en la bitácora.
 *
 * Los errores se lanzan como ValidationException en la clave «equipo».
 */
class ConformarEquipos
{
    public const ERROR = 'equipo';

    // ----- Estudiante -----

    public function crear(Solicitud $solicitud): GrupoTrabajo
    {
        $this->exigirQuePuedeFormarEquipo($solicitud, 'Solo los estudiantes con la Clínica Tecnológica aprobada forman equipos.');
        $this->exigirPlazoDeEstudiantes($solicitud->periodo, 'Coordinación te ubicará en un equipo.');

        return DB::transaction(function () use ($solicitud) {
            $inscrito = $this->inscritoBloqueado($solicitud);

            if ($inscrito->grupo) {
                $this->fallar("Ya estás en el {$inscrito->grupo->nombre}: sal de ese equipo antes de crear otro.");
            }

            $grupo = $this->nuevoGrupo($solicitud);
            $this->entrar($inscrito, $grupo);

            BitacoraAuditoria::registrar('crear_equipo', $grupo, $this->detalle($grupo, $solicitud));

            return $grupo;
        });
    }

    public function unirse(Solicitud $solicitud, GrupoTrabajo $grupo): void
    {
        $this->exigirQuePuedeFormarEquipo($solicitud, 'Solo los estudiantes con la Clínica Tecnológica aprobada forman equipos.');
        $this->exigirPlazoDeEstudiantes($solicitud->periodo, 'Coordinación te ubicará en un equipo.');

        DB::transaction(function () use ($solicitud, $grupo) {
            $inscrito = $this->inscritoBloqueado($solicitud);
            $grupo = $this->grupoBloqueado($grupo);

            if ((int) $inscrito->grupo_id === $grupo->id) {
                $this->fallar("Ya estás en el {$grupo->nombre}.");
            }

            if ($inscrito->grupo) {
                $this->fallar("Ya estás en el {$inscrito->grupo->nombre}: sal de ese equipo antes de unirte a otro.");
            }

            $this->exigirMismoCurso($grupo, $solicitud);

            if ($grupo->estaConfirmado()) {
                $this->fallar("El {$grupo->nombre} ya fue confirmado por coordinación: no recibe más integrantes.");
            }

            if (! $grupo->tieneCupo()) {
                $this->fallar("El {$grupo->nombre} ya tiene ".GrupoTrabajo::MAX_INTEGRANTES.' integrantes, el máximo.');
            }

            $this->entrar($inscrito, $grupo);

            BitacoraAuditoria::registrar('unirse_equipo', $grupo, $this->detalle($grupo, $solicitud));
        });
    }

    public function salir(Solicitud $solicitud): GrupoTrabajo
    {
        return DB::transaction(function () use ($solicitud) {
            $inscrito = $solicitud->inscrito()->lockForUpdate()->first();
            $grupo = $inscrito?->grupo;

            if (! $grupo) {
                $this->fallar('No estás en un equipo.');
            }

            $this->exigirPeriodoVigente($grupo->periodo);
            $this->exigirPlazoDeEstudiantes($grupo->periodo, 'para cambiarte de equipo, habla con coordinación.');

            if ($grupo->estaConfirmado()) {
                $this->fallar("El {$grupo->nombre} ya fue confirmado: para salir, habla con coordinación.");
            }

            $inscrito->update(['grupo_id' => null]);

            BitacoraAuditoria::registrar('salir_equipo', $grupo, $this->detalle($grupo, $solicitud));
            $this->borrarSiQuedoVacio($grupo);

            return $grupo;
        });
    }

    // ----- Coordinación o Dirección -----

    /**
     * Mueve al estudiante a otro equipo ($destino), a uno nuevo ('nuevo') o fuera de todo
     * equipo (null). Con $excepcion, y solo si le corresponde (motivoSinExcepcion), puede
     * entrar a un equipo lleno, que queda con uno sobre el máximo.
     */
    public function mover(Solicitud $solicitud, GrupoTrabajo|string|null $destino, bool $excepcion = false): ?GrupoTrabajo
    {
        $this->exigirQuePuedeFormarEquipo($solicitud, 'Solo los estudiantes con la Clínica Tecnológica aprobada van en un equipo.');

        return DB::transaction(function () use ($solicitud, $destino, $excepcion) {
            $inscrito = $this->inscritoBloqueado($solicitud);
            $origen = $inscrito->grupo;
            $sobreElMaximo = false;

            if ($origen?->estaConfirmado()) {
                $this->fallar("El {$origen->nombre} está confirmado: reábrelo para cambiar sus integrantes.");
            }

            if ($destino === 'nuevo') {
                $destino = $this->nuevoGrupo($solicitud);
            } elseif ($destino instanceof GrupoTrabajo) {
                $destino = $this->grupoBloqueado($destino);

                if ($origen && $origen->id === $destino->id) {
                    $this->fallar("Ya está en el {$destino->nombre}.");
                }

                $this->exigirMismoCurso($destino, $solicitud);

                if ($destino->estaConfirmado()) {
                    $this->fallar("El {$destino->nombre} está confirmado: reábrelo para sumar integrantes.");
                }

                $sobreElMaximo = ! $destino->tieneCupo();

                if ($sobreElMaximo) {
                    $this->exigirExcepcion($solicitud, $origen, $destino, $excepcion);
                }
            } elseif (! $origen) {
                $this->fallar('No está en un equipo.');
            }

            $destino ? $this->entrar($inscrito, $destino) : $inscrito->update(['grupo_id' => null]);

            BitacoraAuditoria::registrar('mover_integrante', $solicitud, [
                'estudiante' => $solicitud->estudiante->usuario->nombre_completo,
                'solicitud' => $solicitud->folio,
                'desde' => $origen?->nombre,
                'hacia' => $destino?->nombre,
                ...($sobreElMaximo ? ['excepcion' => true] : []),
            ]);

            if ($origen) {
                $this->borrarSiQuedoVacio($origen);
            }

            return $destino;
        });
    }

    /**
     * Ubica a los estudiantes de esa carrera y periodo con la Clínica aprobada que siguen sin
     * equipo, en el orden de la lista (por nombre): primero completa los equipos en formación a
     * los que les faltan integrantes para el mínimo, después los que tienen cupo, y con el resto
     * forma equipos nuevos de 3 (o de 2, para que nadie quede solo). Los equipos confirmados no
     * se tocan. Si queda una sola persona y no hay cupo, sigue sin equipo: Coordinación la suma
     * a uno con «Excepción», o reabre un equipo confirmado que tenga cupo (confirmadosConCupo).
     * Cada ubicación queda en la bitácora (mover_integrante, reparto).
     *
     * @return array{existentes: int, nuevos: array<string, int>, sinUbicar: list<string>, bajoMinimo: list<string>, confirmadosConCupo: list<string>}
     */
    public function repartir(PeriodoAcademico $periodo, int $carreraId): array
    {
        $this->exigirPeriodoVigente($periodo);

        if (! $periodo->permiteRepartirEquipos()) {
            $this->fallar('Los estudiantes forman sus equipos hasta el '.$periodo->cierre_inscripcion->format('d/m/Y')
                .', cierre de la inscripción: después podrás repartir a quienes sigan sin equipo.');
        }

        return DB::transaction(function () use ($periodo, $carreraId) {
            $grupos = GrupoTrabajo::de($periodo, $carreraId)
                ->where('estado', GrupoTrabajo::EN_FORMACION)
                ->withCount('integrantes')
                ->enOrden()
                ->lockForUpdate()
                ->get();

            $cola = Solicitud::sinEquipo($periodo, $carreraId)
                ->with(['estudiante.usuario', 'periodo'])
                ->lockForUpdate()
                ->get()
                ->sortBy(fn (Solicitud $solicitud) => $solicitud->estudiante->usuario->nombre_completo)
                ->values()
                ->all();

            $existentes = 0;
            $ubicarEn = function (GrupoTrabajo $grupo) use (&$cola, &$existentes) {
                $this->ubicar(array_shift($cola), $grupo);
                $grupo->integrantes_count++;
                $existentes++;
            };

            // 1. Los equipos que no llegan al mínimo.
            foreach ($grupos as $grupo) {
                while ($cola && $grupo->integrantes_count < GrupoTrabajo::MIN_INTEGRANTES) {
                    $ubicarEn($grupo);
                }
            }

            // 2. Los equipos con cupo, salvo que eso deje a una persona sola para un equipo nuevo:
            //    entonces esa y otra más forman uno de 2.
            $cupos = $grupos->sum(fn (GrupoTrabajo $grupo) => max(0, GrupoTrabajo::MAX_INTEGRANTES - $grupo->integrantes_count));
            $paraNuevos = max(0, count($cola) - $cupos);

            if ($paraNuevos === 1 && $cupos > 0) {
                $paraNuevos = 2;
            }

            foreach ($grupos as $grupo) {
                while (count($cola) > $paraNuevos && $grupo->integrantes_count < GrupoTrabajo::MAX_INTEGRANTES) {
                    $ubicarEn($grupo);
                }
            }

            // 3. Equipos nuevos con el resto. Una persona sola no forma equipo.
            $sinUbicar = count($cola) === 1 ? [array_shift($cola)->estudiante->usuario->nombre_completo] : [];
            $nuevos = [];

            foreach (self::tamanosDeEquiposNuevos(count($cola)) as $tamano) {
                $grupo = $this->nuevoGrupo($cola[0]);

                for ($i = 0; $i < $tamano; $i++) {
                    $this->ubicar(array_shift($cola), $grupo);
                }

                $nuevos[$grupo->nombre] = $tamano;
            }

            return [
                'existentes' => $existentes,
                'nuevos' => $nuevos,
                'sinUbicar' => $sinUbicar,
                'bajoMinimo' => $grupos->filter(fn (GrupoTrabajo $grupo) => $grupo->integrantes_count < GrupoTrabajo::MIN_INTEGRANTES)
                    ->pluck('nombre')->all(),
                // Con un equipo confirmado con cupo, a quien quedó solo no le corresponde la «Excepción».
                'confirmadosConCupo' => $sinUbicar === [] ? [] : GrupoTrabajo::de($periodo, $carreraId)
                    ->where('estado', GrupoTrabajo::CONFIRMADO)
                    ->withCount('integrantes')
                    ->enOrden()
                    ->get()
                    ->filter(fn (GrupoTrabajo $grupo) => $grupo->tieneCupo())
                    ->pluck('nombre')->values()->all(),
            ];
        });
    }

    /**
     * Cómo dividir a $cantidad personas (2 o más) en equipos nuevos: de 3, y uno o dos de 2
     * cuando no calza (4 → 2 + 2; 5 → 3 + 2; 7 → 3 + 2 + 2).
     *
     * @return list<int>
     */
    public static function tamanosDeEquiposNuevos(int $cantidad): array
    {
        if ($cantidad < GrupoTrabajo::MIN_INTEGRANTES) {
            return [];
        }

        $deDos = [0 => 0, 1 => 2, 2 => 1][$cantidad % 3];

        return [...array_fill(0, intdiv($cantidad - 2 * $deDos, 3), 3), ...array_fill(0, $deDos, 2)];
    }

    public function confirmar(GrupoTrabajo $grupo): void
    {
        DB::transaction(function () use ($grupo) {
            $grupo = $this->grupoBloqueado($grupo);
            $this->exigirPeriodoVigente($grupo->periodo);

            if ($grupo->estaConfirmado()) {
                $this->fallar("El {$grupo->nombre} ya estaba confirmado.");
            }

            $cantidad = $grupo->cantidadIntegrantes();

            if ($cantidad < GrupoTrabajo::MIN_INTEGRANTES) {
                $this->fallar("El {$grupo->nombre} tiene {$cantidad} ".($cantidad === 1 ? 'integrante' : 'integrantes')
                    .': un equipo necesita al menos '.GrupoTrabajo::MIN_INTEGRANTES.'.');
            }

            $grupo->update(['estado' => GrupoTrabajo::CONFIRMADO]);

            BitacoraAuditoria::registrar('confirmar_equipo', $grupo, $this->detalle($grupo) + ['integrantes' => $cantidad]);
        });
    }

    public function reabrir(GrupoTrabajo $grupo): void
    {
        DB::transaction(function () use ($grupo) {
            $grupo = $this->grupoBloqueado($grupo);
            $this->exigirPeriodoVigente($grupo->periodo);

            if (! $grupo->estaConfirmado()) {
                $this->fallar("El {$grupo->nombre} no está confirmado.");
            }

            $grupo->update(['estado' => GrupoTrabajo::EN_FORMACION]);

            BitacoraAuditoria::registrar('reabrir_equipo', $grupo, $this->detalle($grupo));
        });
    }

    /** La misma sección para todos los integrantes (null la quita). También en un equipo confirmado. */
    public function asignarSeccion(GrupoTrabajo $grupo, ?string $seccion): void
    {
        DB::transaction(function () use ($grupo, $seccion) {
            $grupo->load('integrantes');
            $antes = $grupo->seccionComun();

            $grupo->integrantes()->update(['seccion' => $seccion]);

            BitacoraAuditoria::registrar('asignar_seccion', $grupo, $this->detalle($grupo) + ['antes' => $antes, 'despues' => $seccion]);
        });
    }

    // ----- Reglas -----

    /**
     * Por qué no le corresponde la «Excepción» a este estudiante (null: le corresponde). Es solo
     * para que nadie curse solo el Taller (HU-03 E2: equipos de 2 a 3): el estudiante quedó solo
     * (sin equipo o como único integrante del suyo), ningún otro equipo de su periodo y carrera
     * tiene cupo (tampoco uno confirmado, que se puede reabrir) y no hay otro estudiante sin equipo
     * con quien formar uno. Entonces puede entrar a un equipo lleno como 4.º integrante.
     *
     * @param  GrupoTrabajo|null  $propio  Su equipo, si tiene, con los integrantes contados o cargados.
     * @param  Collection<int, GrupoTrabajo>  $grupos  Los equipos de su periodo y carrera, también con los integrantes.
     * @param  int  $otrosSinEquipo  Los demás estudiantes de su periodo y carrera con la Clínica aprobada y sin equipo.
     */
    public static function motivoSinExcepcion(Solicitud $solicitud, ?GrupoTrabajo $propio, Collection $grupos, int $otrosSinEquipo): ?string
    {
        if ($propio && $propio->cantidadIntegrantes() > 1) {
            return "{$solicitud->estudiante->usuario->nombre_completo} está en el {$propio->nombre}, con más integrantes.";
        }

        $conCupo = $grupos->first(fn (GrupoTrabajo $grupo) => ! $grupo->is($propio) && $grupo->tieneCupo());

        if ($conCupo) {
            return $conCupo->estaConfirmado()
                ? "El {$conCupo->nombre} todavía tiene cupo: está confirmado, reábrelo para sumar integrantes."
                : "El {$conCupo->nombre} todavía tiene cupo.";
        }

        return match (true) {
            $otrosSinEquipo === 1 => 'Hay otro estudiante sin equipo: pueden formar uno entre los dos.',
            $otrosSinEquipo > 1 => "Hay {$otrosSinEquipo} estudiantes más sin equipo: pueden formar equipos entre ellos.",
            default => null,
        };
    }

    /**
     * Un equipo lleno recibe a uno más solo como excepción: si al estudiante le corresponde
     * (motivoSinExcepcion) y Coordinación marca «Excepción». Nunca pasa de uno sobre el máximo.
     */
    private function exigirExcepcion(Solicitud $solicitud, ?GrupoTrabajo $origen, GrupoTrabajo $destino, bool $excepcion): void
    {
        $cantidad = $destino->cantidadIntegrantes();

        if ($cantidad > GrupoTrabajo::MAX_INTEGRANTES) {
            $this->fallar("El {$destino->nombre} ya tiene {$cantidad} integrantes: con la «Excepción», un equipo llega como máximo a "
                .(GrupoTrabajo::MAX_INTEGRANTES + 1).'.');
        }

        $grupos = GrupoTrabajo::de($solicitud->periodo, $solicitud->estudiante->carrera_id)->withCount('integrantes')->get();
        $otrosSinEquipo = Solicitud::sinEquipo($solicitud->periodo, $solicitud->estudiante->carrera_id)->whereKeyNot($solicitud->id)->count();
        $motivo = self::motivoSinExcepcion($solicitud, $origen ? $grupos->firstWhere('id', $origen->id) : null, $grupos, $otrosSinEquipo);

        if ($motivo !== null) {
            $this->fallar("El {$destino->nombre} ya tiene {$cantidad} integrantes, el máximo. {$motivo} La «Excepción» es solo para "
                .'quien quedó solo y no tiene ningún equipo con cupo.');
        }

        if (! $excepcion) {
            $this->fallar("El {$destino->nombre} ya tiene {$cantidad} integrantes. Si corresponde, marca «Excepción» para sumar uno más.");
        }
    }

    private function exigirQuePuedeFormarEquipo(Solicitud $solicitud, string $mensaje): void
    {
        if ($solicitud->estado_actual?->codigo !== Estado::APROBADA || ! $solicitud->modalidad->tallerEsGrupal()) {
            $this->fallar($mensaje);
        }

        $this->exigirPeriodoVigente($solicitud->periodo);
    }

    private function exigirPeriodoVigente(PeriodoAcademico $periodo): void
    {
        if ($periodo->terminado()) {
            $this->fallar("El periodo {$periodo->nombre} terminó: sus equipos ya no cambian.");
        }
    }

    /** Cerrada la inscripción, el estudiante ya no crea, se une ni sale de un equipo: lo hace Coordinación. */
    private function exigirPlazoDeEstudiantes(PeriodoAcademico $periodo, string $queHacer): void
    {
        if (! $periodo->equiposAbiertosAEstudiantes()) {
            $this->fallar("La inscripción del {$periodo->nombre} cerró el {$periodo->cierre_inscripcion->format('d/m/Y')}: {$queHacer}");
        }
    }

    /** Los integrantes son de la misma carrera y del mismo periodo (HU-03 E2). */
    private function exigirMismoCurso(GrupoTrabajo $grupo, Solicitud $solicitud): void
    {
        if ((int) $grupo->periodo_id !== (int) $solicitud->periodo_id || (int) $grupo->carrera_id !== (int) $solicitud->estudiante->carrera_id) {
            $this->fallar("El {$grupo->nombre} es de otra carrera o de otro periodo.");
        }
    }

    // ----- Apoyo -----

    private function inscritoBloqueado(Solicitud $solicitud): Inscrito
    {
        $inscrito = Inscrito::deSolicitud($solicitud);

        return Inscrito::whereKey($inscrito->id)->lockForUpdate()->with('grupo')->firstOrFail();
    }

    private function grupoBloqueado(GrupoTrabajo $grupo): GrupoTrabajo
    {
        return GrupoTrabajo::whereKey($grupo->id)->lockForUpdate()->withCount('integrantes')->firstOrFail();
    }

    /** El primer «Grupo N» libre de su periodo y carrera (si dos lo toman a la vez, el segundo prueba con el siguiente). */
    private function nuevoGrupo(Solicitud $solicitud): GrupoTrabajo
    {
        for ($intento = 1; ; $intento++) {
            try {
                return GrupoTrabajo::create([
                    'periodo_id' => $solicitud->periodo_id,
                    'carrera_id' => $solicitud->estudiante->carrera_id,
                    'nombre' => GrupoTrabajo::siguienteNombre($solicitud->periodo, $solicitud->estudiante->carrera_id),
                    'estado' => GrupoTrabajo::EN_FORMACION,
                ]);
            } catch (UniqueConstraintViolationException $error) {
                if ($intento === 3) {
                    throw $error;
                }
            }
        }
    }

    /** Al entrar a un equipo que ya tiene sección, el estudiante toma esa misma sección. */
    private function entrar(Inscrito $inscrito, GrupoTrabajo $grupo): void
    {
        $secciones = $grupo->integrantes()->pluck('seccion')->unique();

        $inscrito->update([
            'grupo_id' => $grupo->id,
            ...($secciones->count() === 1 && $secciones->first() !== null ? ['seccion' => $secciones->first()] : []),
        ]);
    }

    /** Una ubicación del reparto automático: entra al equipo y queda en la bitácora. */
    private function ubicar(Solicitud $solicitud, GrupoTrabajo $grupo): void
    {
        $this->entrar(Inscrito::deSolicitud($solicitud), $grupo);

        BitacoraAuditoria::registrar('mover_integrante', $solicitud, [
            'estudiante' => $solicitud->estudiante->usuario->nombre_completo,
            'solicitud' => $solicitud->folio,
            'desde' => null,
            'hacia' => $grupo->nombre,
            'reparto' => true,
        ]);
    }

    private function borrarSiQuedoVacio(GrupoTrabajo $grupo): void
    {
        if (! $grupo->integrantes()->exists()) {
            $grupo->delete();
        }
    }

    private function detalle(GrupoTrabajo $grupo, ?Solicitud $solicitud = null): array
    {
        return [
            'equipo' => $grupo->nombre,
            'periodo' => $grupo->periodo->nombre,
            ...($solicitud ? ['estudiante' => $solicitud->estudiante->usuario->nombre_completo, 'solicitud' => $solicitud->folio] : []),
        ];
    }

    private function fallar(string $mensaje): never
    {
        throw ValidationException::withMessages([self::ERROR => $mensaje]);
    }
}
