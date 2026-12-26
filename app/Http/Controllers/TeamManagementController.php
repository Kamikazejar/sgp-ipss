<?php

namespace App\Http\Controllers;

use App\Actions\AsignarSeccionTaller;
use App\Actions\ConformarEquipos;
use App\Actions\InscribirDeOficio;
use App\Models\Carrera;
use App\Models\GrupoTrabajo;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Support\InformeTaller;
use App\Support\ListaTaller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Equipos y secciones del Taller de Integración, para quien tenga la casilla «equipos.gestionar»
 * (de inicio, Dirección y Coordinación) y el administrador. Cada uno ve sus carreras, por periodo:
 * - los equipos de la Clínica Tecnológica (RF_13): mueve integrantes, confirma o reabre equipos y
 *   les asigna la sección; cerrada la inscripción, reparte de una vez a quienes quedaron sin equipo;
 * - la sección de quienes cursan el Taller en forma individual, y una para todos los que no tienen;
 * - el informe del Taller (quién está en qué sección y equipo), en pantalla y en planilla;
 * - la lista del Taller (HU-05): sube la lista del periodo e inscribe de oficio en la Clínica a quien
 *   no tiene solicitud, creando su cuenta básica si no la tiene.
 * Las reglas están en App\Actions\ConformarEquipos, App\Actions\AsignarSeccionTaller y
 * App\Actions\InscribirDeOficio.
 */
class TeamManagementController extends Controller
{
    /** La sección: letras y números, como el «51» de «T3-26-(51)-TALLER DE INTEGRACIÓN PROFESIONAL». */
    private const REGLAS_SECCION = ['alpha_num:ascii', 'max:10'];

    private const MENSAJES_SECCION = [
        'seccion.required' => 'Escribe la sección, por ejemplo 51.',
        'seccion.alpha_num' => 'La sección lleva solo letras y números, por ejemplo 51.',
        'seccion.max' => 'La sección no puede superar 10 caracteres.',
    ];

    public function index(Request $request): View
    {
        [$carreras, $periodos, $periodo, $carrera] = $this->filtros($request);
        $informe = $periodo && $carrera ? InformeTaller::de($periodo, $carrera) : null;

        return view('equipos.gestion', [
            'carreras' => $carreras,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'carrera' => $carrera,
            'informe' => $informe,
            'grupos' => $informe?->grupos ?? collect(),
            'sinEquipo' => $informe?->sinEquipo ?? collect(),
            'individuales' => $informe?->individuales ?? collect(),
            'vigente' => $periodo && ! $periodo->terminado(),
        ]);
    }

    /** Informe del Taller: quién está en qué sección y en qué equipo, y qué falta resolver. */
    public function report(Request $request): View
    {
        [$carreras, $periodos, $periodo, $carrera] = $this->filtros($request);

        return view('equipos.informe', [
            'carreras' => $carreras,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'carrera' => $carrera,
            'informe' => $periodo && $carrera ? InformeTaller::de($periodo, $carrera) : null,
        ]);
    }

    /** Lista del Taller (HU-05): la planilla del periodo, para inscribir de oficio a quien no tiene solicitud. */
    public function roster(Request $request): View
    {
        [$carreras, $periodos, $periodo, $carrera] = $this->filtros($request);

        return view('equipos.lista', [
            'carreras' => $carreras,
            'periodos' => $periodos,
            'periodo' => $periodo,
            'carrera' => $carrera,
        ]);
    }

    public function import(Request $request, InscribirDeOficio $inscribir): RedirectResponse
    {
        [$periodo, $carrera] = $this->cursoPedido($request);

        $request->validate([
            ListaTaller::ERROR => ['required', 'file', 'extensions:csv,txt', 'max:1024'],
        ], [
            'lista.required' => 'Elige la planilla con la lista (.csv).',
            'lista.file' => 'No se pudo subir el archivo. Inténtalo de nuevo.',
            'lista.uploaded' => 'No se pudo subir el archivo. Inténtalo de nuevo.',
            'lista.extensions' => 'La lista debe ser una planilla .csv: en Excel, «Guardar como» y elige «CSV UTF-8 (delimitado por comas)».',
            'lista.max' => 'La planilla no puede superar 1 MB.',
        ]);

        $archivo = $request->file(ListaTaller::ERROR);
        $filas = ListaTaller::leer((string) file_get_contents($archivo->getRealPath()));

        return redirect()->route('staff.teams.roster', ['periodo' => $periodo->id, 'carrera' => $carrera->id])
            ->with('lista_resultado', [
                ...$inscribir($periodo, $carrera, $request->user(), $filas),
                'filas' => count($filas),
                'archivo' => mb_substr($archivo->getClientOriginalName(), 0, 120),
            ]);
    }

    /** La plantilla vacía de la lista del Taller. */
    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            echo ListaTaller::plantilla();
        }, 'plantilla-lista-taller.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** El informe como planilla para Excel: una fila por estudiante. */
    public function download(Request $request): StreamedResponse
    {
        [$periodo, $carrera] = $this->cursoPedido($request);
        $informe = InformeTaller::de($periodo, $carrera);

        return response()->streamDownload(function () use ($informe) {
            echo $informe->csv();
        }, $informe->nombreArchivo(), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Reparte a los estudiantes sin equipo del periodo y la carrera (ConformarEquipos::repartir). */
    public function distribute(Request $request, ConformarEquipos $equipos): RedirectResponse
    {
        [$periodo, $carrera] = $this->cursoPedido($request);

        $resultado = $equipos->repartir($periodo, $carrera->id);

        $confirmadoConCupo = $resultado['confirmadosConCupo'][0] ?? null;

        return $this->volver($periodo->id, $carrera->id, self::mensajeDeReparto($resultado))
            ->with('equipos_avisos', [
                ...array_map(fn (string $nombre) => $confirmadoConCupo
                    ? "{$nombre} sigue sin equipo: los equipos en formación están llenos, pero el {$confirmadoConCupo}, confirmado, tiene cupo. Reábrelo para sumar ahí a {$nombre}."
                    : "{$nombre} sigue sin equipo: no quedan equipos con cupo. Súmalo a uno marcando «Excepción».", $resultado['sinUbicar']),
                ...array_map(fn (string $grupo) => "El {$grupo} sigue con menos de ".GrupoTrabajo::MIN_INTEGRANTES.' integrantes: no alcanzaron los estudiantes sin equipo.', $resultado['bajoMinimo']),
            ]);
    }

    /**
     * «Se ubicó a 5 estudiantes: 2 en equipos que ya existían y 3 en el equipo nuevo Grupo 4.»
     *
     * @param  array{existentes: int, nuevos: array<string, int>, sinUbicar: list<string>, bajoMinimo: list<string>, confirmadosConCupo: list<string>}  $resultado
     */
    private static function mensajeDeReparto(array $resultado): string
    {
        $enNuevos = array_sum($resultado['nuevos']);
        $ubicados = $resultado['existentes'] + $enNuevos;

        if ($ubicados === 0) {
            return $resultado['sinUbicar'] ? 'No se pudo ubicar a nadie.' : 'No había estudiantes sin equipo que repartir.';
        }

        $partes = [];

        if ($resultado['existentes'] > 0) {
            $partes[] = $resultado['existentes'] === 1 ? '1 en un equipo que ya existía' : "{$resultado['existentes']} en equipos que ya existían";
        }

        if ($enNuevos > 0) {
            $nombres = collect(array_keys($resultado['nuevos']))->join(', ', ' y ');
            $partes[] = count($resultado['nuevos']) === 1 ? "{$enNuevos} en el equipo nuevo {$nombres}" : "{$enNuevos} en los equipos nuevos {$nombres}";
        }

        return 'Se ubicó a '.($ubicados === 1 ? '1 estudiante' : "{$ubicados} estudiantes").': '.implode(' y ', $partes)
            .'. Revisa los equipos y confírmalos.';
    }

    public function move(Request $request, Solicitud $solicitud, ConformarEquipos $equipos): RedirectResponse
    {
        $this->exigirSolicitudACargo($request, $solicitud);

        // destino: id de un equipo, «nuevo» (uno nuevo) o «ninguno» (sin equipo).
        $datos = $request->validate([
            'destino' => ['required', 'regex:/^(nuevo|ninguno|\d+)$/'],
            'excepcion' => ['nullable', 'boolean'],
        ], [
            'destino.required' => 'Elige a qué equipo va el estudiante.',
            'destino.regex' => 'Elige un equipo de la lista.',
        ]);

        $destino = match ($datos['destino']) {
            'ninguno' => null,
            'nuevo' => 'nuevo',
            default => GrupoTrabajo::findOrFail((int) $datos['destino']),
        };

        $origen = $solicitud->inscrito?->grupo?->nombre;
        $grupo = $equipos->mover($solicitud, $destino, (bool) ($datos['excepcion'] ?? false));
        $nombre = $solicitud->estudiante->usuario->nombre_completo;

        return $this->volver($solicitud->periodo_id, $solicitud->estudiante->carrera_id, match (true) {
            $grupo === null => "{$nombre} quedó sin equipo (salió del {$origen}).",
            $origen === null => "{$nombre} quedó en el {$grupo->nombre}.",
            default => "{$nombre} pasó del {$origen} al {$grupo->nombre}.",
        });
    }

    public function confirm(Request $request, GrupoTrabajo $grupo, ConformarEquipos $equipos): RedirectResponse
    {
        $this->exigirACargo($request, $grupo);
        $equipos->confirmar($grupo);

        return $this->volver($grupo->periodo_id, $grupo->carrera_id, "{$grupo->nombre} confirmado: sus integrantes ya no pueden salir ni sumarse otros.");
    }

    public function reopen(Request $request, GrupoTrabajo $grupo, ConformarEquipos $equipos): RedirectResponse
    {
        $this->exigirACargo($request, $grupo);
        $equipos->reabrir($grupo);

        return $this->volver($grupo->periodo_id, $grupo->carrera_id, "{$grupo->nombre} reabierto: vuelve a estar en formación.");
    }

    public function section(Request $request, GrupoTrabajo $grupo, ConformarEquipos $equipos): RedirectResponse
    {
        $this->exigirACargo($request, $grupo);

        $datos = $request->validateWithBag('seccion_'.$grupo->id, ['seccion' => ['nullable', ...self::REGLAS_SECCION]], self::MENSAJES_SECCION);

        $seccion = $datos['seccion'] ?? null;
        $equipos->asignarSeccion($grupo, $seccion);

        return $this->volver($grupo->periodo_id, $grupo->carrera_id, $seccion === null
            ? "{$grupo->nombre}: se quitó la sección."
            : "{$grupo->nombre}: sección {$seccion} asignada a sus integrantes.");
    }

    /** Sección de un estudiante que cursa el Taller en forma individual. */
    public function individualSection(Request $request, Solicitud $solicitud, AsignarSeccionTaller $secciones): RedirectResponse
    {
        $this->exigirSolicitudACargo($request, $solicitud);

        $datos = $request->validateWithBag('seccion_solicitud_'.$solicitud->id, ['seccion' => ['nullable', ...self::REGLAS_SECCION]], self::MENSAJES_SECCION);

        $seccion = $datos['seccion'] ?? null;
        $secciones->aIndividual($solicitud, $seccion);
        $nombre = $solicitud->estudiante->usuario->nombre_completo;

        return $this->volver($solicitud->periodo_id, $solicitud->estudiante->carrera_id, $seccion === null
            ? "{$nombre}: se quitó la sección."
            : "{$nombre}: sección {$seccion} asignada.");
    }

    /** La misma sección para los equipos y los estudiantes individuales que todavía no tienen. */
    public function bulkSection(Request $request, AsignarSeccionTaller $secciones): RedirectResponse
    {
        [$periodo, $carrera] = $this->cursoPedido($request);

        $datos = $request->validateWithBag('seccion_todos', ['seccion' => ['required', ...self::REGLAS_SECCION]], self::MENSAJES_SECCION);

        $resultado = $secciones->aTodosSinSeccion($periodo, $carrera->id, $datos['seccion']);

        return $this->volver($periodo->id, $carrera->id, self::mensajeDeSecciones($datos['seccion'], $resultado))
            ->with('equipos_avisos', array_map(
                fn (string $grupo) => "El {$grupo} no cambió: sus integrantes tienen secciones distintas. Guarda una para todo el equipo.",
                $resultado['distintas'],
            ));
    }

    /**
     * «Sección 51 asignada a 2 equipos (5 estudiantes) y a 3 estudiantes individuales.»
     *
     * @param  array{equipos: int, integrantes: int, individuales: int, distintas: list<string>}  $resultado
     */
    private static function mensajeDeSecciones(string $seccion, array $resultado): string
    {
        $partes = [];

        if ($resultado['equipos'] > 0) {
            $partes[] = ($resultado['equipos'] === 1 ? '1 equipo' : "{$resultado['equipos']} equipos")
                .' ('.($resultado['integrantes'] === 1 ? '1 estudiante' : "{$resultado['integrantes']} estudiantes").')';
        }

        if ($resultado['individuales'] > 0) {
            $partes[] = $resultado['individuales'] === 1 ? '1 estudiante individual' : "{$resultado['individuales']} estudiantes individuales";
        }

        return match (true) {
            $partes !== [] => "Sección {$seccion} asignada a ".implode(' y a ', $partes).'.',
            $resultado['distintas'] !== [] => 'No se cambió nada.',
            default => 'Todos los equipos y estudiantes individuales ya tenían sección: no se cambió nada.',
        };
    }

    /**
     * Carreras a cargo, periodos y los elegidos en los filtros (o los de por defecto).
     *
     * @return array{0: Collection<int, Carrera>, 1: Collection<int, PeriodoAcademico>, 2: ?PeriodoAcademico, 3: ?Carrera}
     */
    private function filtros(Request $request): array
    {
        $carreras = $this->carreras($request->user());
        $periodos = PeriodoAcademico::orderByDesc('fecha_inicio')->get();

        return [
            $carreras,
            $periodos,
            $periodos->firstWhere('id', $request->integer('periodo')) ?? $this->periodoPorDefecto($periodos),
            $carreras->firstWhere('id', $request->integer('carrera')) ?? $carreras->first(),
        ];
    }

    /**
     * El periodo y la carrera que pide una acción (404 si la carrera no está a cargo).
     *
     * @return array{0: PeriodoAcademico, 1: Carrera}
     */
    private function cursoPedido(Request $request): array
    {
        $datos = $request->validate([
            'periodo' => ['required', 'integer'],
            'carrera' => ['required', 'integer'],
        ]);

        return [
            PeriodoAcademico::findOrFail($datos['periodo']),
            $this->carreras($request->user())->firstWhere('id', (int) $datos['carrera']) ?? abort(404),
        ];
    }

    /** @return Collection<int, Carrera> */
    private function carreras(Usuario $usuario): Collection
    {
        return ($usuario->esAdministrador() ? Carrera::query() : $usuario->carrerasACargo())->orderBy('nombre')->get();
    }

    /** El periodo en curso; si no hay, el último cuya inscripción ya abrió; si no, el más reciente. */
    private function periodoPorDefecto(Collection $periodos): ?PeriodoAcademico
    {
        $hoy = now()->startOfDay();

        return $periodos->first(fn (PeriodoAcademico $periodo) => $periodo->fecha_inicio->lte($hoy) && $periodo->fecha_fin->gte($hoy))
            ?? $periodos->first(fn (PeriodoAcademico $periodo) => $periodo->apertura_inscripcion->lte($hoy))
            ?? $periodos->first();
    }

    private function exigirACargo(Request $request, GrupoTrabajo $grupo): void
    {
        abort_unless($this->carreras($request->user())->contains('id', $grupo->carrera_id), 404);
    }

    private function exigirSolicitudACargo(Request $request, Solicitud $solicitud): void
    {
        abort_unless(Solicitud::whereKey($solicitud->id)->aCargoDe($request->user())->exists(), 404);
    }

    private function volver(int $periodoId, int $carreraId, string $mensaje): RedirectResponse
    {
        return redirect()->route('staff.teams.index', ['periodo' => $periodoId, 'carrera' => $carreraId])
            ->with('equipos_resultado', $mensaje);
    }
}
