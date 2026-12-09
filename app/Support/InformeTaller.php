<?php

namespace App\Support;

use App\Models\Carrera;
use App\Models\GrupoTrabajo;
use App\Models\Inscrito;
use App\Models\PeriodoAcademico;
use App\Models\Solicitud;
use Illuminate\Support\Collection;

/**
 * El Taller de Integración de un periodo y una carrera: quién lo cursa, en qué sección y en qué
 * equipo (o en forma individual), y qué falta resolver. Lo usan la pantalla «Equipos» y el
 * informe que Coordinación y Dirección descargan para armar fuera de la plataforma los grupos
 * de cada sección (por ejemplo, en Teams).
 *
 * Cursa el Taller quien tiene la práctica aprobada en el periodo: en equipo, la Clínica
 * Tecnológica (HU-03 E2); en forma individual, las demás modalidades (HU-01 E2, HU-02 E2).
 * La sección de un equipo es la que comparten sus integrantes: si difieren, cuenta como sin sección.
 */
final class InformeTaller
{
    /** Columnas de la planilla (una fila por estudiante). */
    public const COLUMNAS = ['Sección', 'Asignatura', 'Equipo', 'Estado del equipo', 'Taller', 'Modalidad', 'Estudiante', 'RUT', 'Correo', 'Solicitud'];

    /** @var Collection<int, array{seccion: ?string, grupo: ?GrupoTrabajo, solicitud: Solicitud}>|null */
    private ?Collection $filas = null;

    /**
     * @param  Collection<int, GrupoTrabajo>  $grupos  con sus integrantes, cada uno con su solicitud
     * @param  Collection<int, Solicitud>  $individuales  ordenadas por nombre, con su inscrito
     * @param  Collection<int, Solicitud>  $sinEquipo  de la Clínica, ordenadas por nombre
     */
    private function __construct(
        public readonly PeriodoAcademico $periodo,
        public readonly Carrera $carrera,
        public readonly Collection $grupos,
        public readonly Collection $individuales,
        public readonly Collection $sinEquipo,
    ) {}

    public static function de(PeriodoAcademico $periodo, Carrera $carrera): self
    {
        $porNombre = fn (Solicitud $solicitud) => $solicitud->estudiante->usuario->nombre_completo;

        return new self(
            $periodo,
            $carrera,
            GrupoTrabajo::de($periodo, $carrera->id)
                ->with(['integrantes.solicitud.estudiante.usuario', 'integrantes.solicitud.modalidad', 'integrantes.solicitud.primerHistorial.estado'])
                ->enOrden()
                ->get(),
            Solicitud::individualesDelTaller($periodo, $carrera->id)
                ->with(['estudiante.usuario', 'modalidad', 'inscrito', 'primerHistorial.estado'])
                ->get()->sortBy($porNombre)->values(),
            Solicitud::sinEquipo($periodo, $carrera->id)
                ->with(['estudiante.usuario', 'modalidad', 'inscrito', 'primerHistorial.estado'])
                ->get()->sortBy($porNombre)->values(),
        );
    }

    // ----- Cifras -----

    public function totalEstudiantes(): int
    {
        return $this->enEquipo() + $this->individuales->count() + $this->sinEquipo->count();
    }

    public function enEquipo(): int
    {
        return $this->grupos->sum(fn (GrupoTrabajo $grupo) => $grupo->integrantes->count());
    }

    /** @return Collection<int, GrupoTrabajo> */
    public function confirmados(): Collection
    {
        return $this->grupos->filter(fn (GrupoTrabajo $grupo) => $grupo->estaConfirmado())->values();
    }

    /** @return Collection<int, GrupoTrabajo> */
    public function enFormacion(): Collection
    {
        return $this->grupos->reject(fn (GrupoTrabajo $grupo) => $grupo->estaConfirmado())->values();
    }

    /** Equipos sobre el máximo: Coordinación sumó integrantes como excepción. @return Collection<int, GrupoTrabajo> */
    public function excepciones(): Collection
    {
        return $this->grupos->filter(fn (GrupoTrabajo $grupo) => $grupo->integrantes->count() > GrupoTrabajo::MAX_INTEGRANTES)->values();
    }

    /** @return Collection<int, GrupoTrabajo> */
    public function bajoMinimo(): Collection
    {
        return $this->grupos->filter(fn (GrupoTrabajo $grupo) => $grupo->integrantes->count() < GrupoTrabajo::MIN_INTEGRANTES)->values();
    }

    /** Equipos cuyos integrantes tienen secciones distintas. @return Collection<int, GrupoTrabajo> */
    public function seccionesDistintas(): Collection
    {
        return $this->grupos->filter(fn (GrupoTrabajo $grupo) => $grupo->integrantes->pluck('seccion')->uniqueStrict()->count() > 1)->values();
    }

    /** Estudiantes en un equipo o individuales que todavía no tienen sección. */
    public function sinSeccion(): int
    {
        return $this->filas()->filter(fn (array $fila) => $fila['seccion'] === null)->count();
    }

    /**
     * Lo que falta para cerrar el Taller del periodo. Cada punto trae qué hacer (ayuda) y su
     * detalle: los equipos o estudiantes afectados, para llevar a cada uno a «Equipos».
     *
     * @return list<array{texto: string, ayuda: string, detalle: list<array{texto: string, grupo: ?GrupoTrabajo, solicitud: ?Solicitud}>}>
     */
    public function pendientes(): array
    {
        $pendientes = [];
        $min = GrupoTrabajo::MIN_INTEGRANTES;
        $nombres = fn (iterable $grupos) => collect($grupos)->pluck('nombre')->join(', ', ' y ');
        $deEquipo = fn (GrupoTrabajo $grupo, string $texto) => ['texto' => $texto, 'grupo' => $grupo, 'solicitud' => null];

        if ($this->sinEquipo->isNotEmpty()) {
            $pendientes[] = [
                'texto' => self::plural($this->sinEquipo->count(), 'estudiante', 'estudiantes').' de la Clínica Tecnológica sin equipo.',
                'ayuda' => 'Ubícalos en un equipo: uno por uno o, cerrada la inscripción, con «Repartir automáticamente».',
                'detalle' => $this->sinEquipo->map(fn (Solicitud $solicitud) => [
                    'texto' => self::nombre($solicitud).' · '.$solicitud->estudiante->rut.' · solicitud N.º '.$solicitud->folio,
                    'grupo' => null,
                    'solicitud' => $solicitud,
                ])->all(),
            ];
        }

        $enFormacion = $this->enFormacion();

        if ($enFormacion->isNotEmpty()) {
            $pendientes[] = [
                'texto' => self::plural($enFormacion->count(), 'equipo', 'equipos').' sin confirmar: '.$nombres($enFormacion).'.',
                'ayuda' => 'Un equipo en formación todavía puede cambiar de integrantes. Confírmalo cuando esté completo.',
                'detalle' => $enFormacion->map(fn (GrupoTrabajo $grupo) => $deEquipo($grupo,
                    "{$grupo->nombre}: {$grupo->integrantes->count()} de ".GrupoTrabajo::MAX_INTEGRANTES.' integrantes ('.self::integrantes($grupo).').'))->all(),
            ];
        }

        $bajoMinimo = $this->bajoMinimo();

        if ($bajoMinimo->isNotEmpty()) {
            $pendientes[] = [
                'texto' => "Con menos de {$min} integrantes: ".$nombres($bajoMinimo).'.',
                'ayuda' => "No se pueden confirmar hasta tener al menos {$min}: súmales estudiantes sin equipo o mueve a sus integrantes a otro equipo.",
                'detalle' => $bajoMinimo->map(fn (GrupoTrabajo $grupo) => $deEquipo($grupo,
                    "{$grupo->nombre}: ".self::plural($grupo->integrantes->count(), 'integrante', 'integrantes').' ('.self::integrantes($grupo).'), '
                    .(($falta = $min - $grupo->integrantes->count()) === 1 ? 'le falta 1.' : "le faltan {$falta}.")))->all(),
            ];
        }

        $sinSeccion = $this->sinSeccion();

        if ($sinSeccion > 0) {
            $equipos = $this->grupos->filter(fn (GrupoTrabajo $grupo) => self::seccion($grupo->seccionComun()) === null);
            $individuales = $this->individuales->filter(fn (Solicitud $solicitud) => self::seccion($solicitud->inscrito?->seccion) === null);

            $pendientes[] = [
                'texto' => self::plural($sinSeccion, 'estudiante', 'estudiantes').' sin sección.',
                'ayuda' => 'Sin sección no se sabe en qué grupo del Taller van. Asígnala al equipo completo o a cada estudiante individual.',
                'detalle' => [
                    ...$equipos->map(fn (GrupoTrabajo $grupo) => $deEquipo($grupo, "{$grupo->nombre}: ".self::integrantes($grupo).'.'))->all(),
                    ...$individuales->map(fn (Solicitud $solicitud) => [
                        'texto' => self::nombre($solicitud).' (Taller individual).',
                        'grupo' => null,
                        'solicitud' => $solicitud,
                    ])->all(),
                ],
            ];
        }

        $distintas = $this->seccionesDistintas();

        if ($distintas->isNotEmpty()) {
            $pendientes[] = [
                'texto' => 'Con integrantes en secciones distintas: '.$nombres($distintas).'.',
                'ayuda' => 'Todo el equipo va en la misma sección. Guarda una para el equipo completo.',
                'detalle' => $distintas->map(fn (GrupoTrabajo $grupo) => $deEquipo($grupo, "{$grupo->nombre}: ".self::integrantes($grupo, conSeccion: true).'.'))->all(),
            ];
        }

        return $pendientes;
    }

    /** «Ana Prueba Taller, Bruno Prueba Taller y Carla Prueba Taller» (con la sección de cada uno, si se pide). */
    public static function integrantes(GrupoTrabajo $grupo, bool $conSeccion = false): string
    {
        return $grupo->integrantes
            ->map(fn (Inscrito $integrante) => self::nombre($integrante->solicitud)
                .($conSeccion ? ' ('.(self::seccion($integrante->seccion) ?? 'sin sección').')' : ''))
            ->sort()
            ->join(', ', ' y ');
    }

    // ----- Por sección -----

    /**
     * Las secciones en orden (la 51 antes que la 52), con sus estudiantes: primero los equipos y
     * después los individuales. Al final, si hay, los que todavía no tienen sección (seccion null).
     *
     * @return list<array{seccion: ?string, asignatura: ?string, filas: Collection<int, array{seccion: ?string, grupo: ?GrupoTrabajo, solicitud: Solicitud}>}>
     */
    public function secciones(): array
    {
        $filas = $this->filas();

        $secciones = $filas->pluck('seccion')->reject(fn (?string $seccion) => $seccion === null)->uniqueStrict()->sort(SORT_NATURAL)->values()
            ->map(fn (string $seccion) => [
                'seccion' => $seccion,
                'asignatura' => Inscrito::asignatura($this->periodo, $seccion),
                'filas' => $filas->filter(fn (array $fila) => $fila['seccion'] === $seccion)->values(),
            ]);

        $sinSeccion = $filas->filter(fn (array $fila) => $fila['seccion'] === null)->values();

        if ($sinSeccion->isNotEmpty()) {
            $secciones->push(['seccion' => null, 'asignatura' => null, 'filas' => $sinSeccion]);
        }

        return $secciones->all();
    }

    /**
     * Los correos de esas filas separados por punto y coma, para pegarlos donde se agregan
     * integrantes (un grupo de Teams, un correo).
     *
     * @param  Collection<int, array{solicitud: Solicitud}>  $filas
     */
    public static function correos(Collection $filas): string
    {
        return $filas->map(fn (array $fila) => $fila['solicitud']->estudiante->usuario->email)->join('; ');
    }

    // ----- Planilla -----

    /**
     * La planilla para Excel: UTF-8 con BOM y punto y coma (el separador de Excel en español).
     * Una fila por estudiante, en el orden del informe; al final, los de la Clínica sin equipo.
     */
    public function csv(): string
    {
        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");

        $filas = [self::COLUMNAS];

        foreach ($this->secciones() as $seccion) {
            foreach ($seccion['filas'] as $fila) {
                $filas[] = $this->filaCsv($seccion['seccion'], $fila['grupo'], $fila['solicitud']);
            }
        }

        foreach ($this->sinEquipo as $solicitud) {
            $filas[] = $this->filaCsv(null, null, $solicitud);
        }

        foreach ($filas as $fila) {
            fputcsv($salida, array_map(self::celdaSegura(...), $fila), ';', '"', '');
        }

        rewind($salida);
        $contenido = stream_get_contents($salida);
        fclose($salida);

        return $contenido;
    }

    /** «informe-taller-T3-2026-ingenieria-en-informatica.csv» */
    public function nombreArchivo(): string
    {
        return 'informe-taller-'.$this->periodo->nombre.'-'.str($this->carrera->nombre)->slug().'.csv';
    }

    /** @return list<string> */
    private function filaCsv(?string $seccion, ?GrupoTrabajo $grupo, Solicitud $solicitud): array
    {
        $grupal = $solicitud->modalidad->tallerEsGrupal();

        return [
            $seccion ?? '',
            Inscrito::asignatura($this->periodo, $seccion) ?? '',
            $grupo?->nombre ?? ($grupal ? 'Sin equipo' : 'Individual'),
            $grupo?->estadoTexto() ?? '',
            $grupal ? 'Grupal' : 'Individual',
            $solicitud->nombreDeModalidad(),
            $solicitud->estudiante->usuario->nombre_completo,
            $solicitud->estudiante->rut,
            $solicitud->estudiante->usuario->email,
            (string) $solicitud->folio,
        ];
    }

    /** Excel no debe tomar un nombre que empiece con «=», «+», «-» o «@» como una fórmula. */
    private static function celdaSegura(string $valor): string
    {
        return preg_match('/^[=+\-@\t\r]/', $valor) ? "'".$valor : $valor;
    }

    /** @return Collection<int, array{seccion: ?string, grupo: ?GrupoTrabajo, solicitud: Solicitud}> */
    private function filas(): Collection
    {
        if ($this->filas !== null) {
            return $this->filas;
        }

        $filas = collect();

        foreach ($this->grupos as $grupo) {
            $seccion = self::seccion($grupo->seccionComun());

            $integrantes = $grupo->integrantes->sortBy(fn (Inscrito $integrante) => $integrante->solicitud->estudiante->usuario->nombre_completo);

            foreach ($integrantes as $integrante) {
                $filas->push(['seccion' => $seccion, 'grupo' => $grupo, 'solicitud' => $integrante->solicitud]);
            }
        }

        foreach ($this->individuales as $solicitud) {
            $filas->push(['seccion' => self::seccion($solicitud->inscrito?->seccion), 'grupo' => null, 'solicitud' => $solicitud]);
        }

        return $this->filas = $filas;
    }

    private static function seccion(?string $seccion): ?string
    {
        return $seccion === null || $seccion === '' ? null : $seccion;
    }

    private static function nombre(Solicitud $solicitud): string
    {
        return $solicitud->estudiante->usuario->nombre_completo;
    }

    /** «1 estudiante», «3 estudiantes». */
    private static function plural(int $cantidad, string $uno, string $varios): string
    {
        return $cantidad === 1 ? "1 {$uno}" : "{$cantidad} {$varios}";
    }
}
