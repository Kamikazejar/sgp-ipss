{{--
    Informe del Taller de Integración: quién está en qué sección y en qué equipo (o individual),
    con las cifras y lo que falta resolver. Sirve para armar fuera de la plataforma los grupos de
    cada sección (por ejemplo, en Teams). Ver App\Support\InformeTaller.
--}}
@php
    use App\Models\GrupoTrabajo;
    use App\Support\InformeTaller;

    $max = GrupoTrabajo::MAX_INTEGRANTES;
    $plural = fn (int $cantidad, string $uno, string $varios) => $cantidad === 1 ? "1 {$uno}" : "{$cantidad} {$varios}";
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Informe del Taller de Integración</h2>
    </x-slot>

    <div class="sgp-info">
        Quién cursa el Taller de Integración, en qué sección y en qué equipo, para armar los grupos de cada sección fuera de
        la plataforma (por ejemplo, en Teams). Lo cursan los estudiantes con la práctica aprobada en el periodo: en equipo los
        de la Clínica Tecnológica y en forma individual los de la práctica convencional y las convalidaciones. Los equipos y
        las secciones se ajustan en «Equipos».
    </div>

    @if ($carreras->isEmpty())
        <div class="sgp-detail-panel">
            <p class="sgp-nota">No tienes carreras a cargo: no hay informe que mostrar.</p>
        </div>
    @else
        <div class="sgp-detail-panel">
            <form method="GET" action="{{ route('staff.teams.report') }}" class="sgp-filters sgp-filters-tres" x-data>
                <div>
                    <label for="periodo">Periodo</label>
                    <select name="periodo" id="periodo" x-on:change="$el.form.submit()">
                        @foreach ($periodos as $opcion)
                            <option value="{{ $opcion->id }}" @selected($periodo?->is($opcion))>{{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="carrera">Carrera</label>
                    <select name="carrera" id="carrera" x-on:change="$el.form.submit()">
                        @foreach ($carreras as $opcion)
                            <option value="{{ $opcion->id }}" @selected($carrera?->is($opcion))>{{ $opcion->nombre }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sgp-filter-actions">
                    <button type="submit" class="sgp-primary-button">Ver</button>
                </div>
            </form>
        </div>

        @if ($informe)
            @php
                $filtro = ['periodo' => $periodo->id, 'carrera' => $carrera->id];
                $total = $informe->totalEstudiantes();
                $secciones = $informe->secciones();
                $conSeccion = collect($secciones)->whereNotNull('seccion')->count();
                $excepciones = $informe->excepciones();
                $sinSeccion = $informe->sinSeccion();

                // A dónde lleva cada equipo o estudiante en «Equipos»: a su recuadro o a su fila.
                $equipos = route('staff.teams.index', $filtro);
                $enEquipos = fn (?App\Models\GrupoTrabajo $grupo, ?App\Models\Solicitud $solicitud = null) => $equipos.match (true) {
                    $grupo !== null => '#equipo-'.$grupo->id,
                    $solicitud === null => '',
                    $solicitud->modalidad->tallerEsGrupal() => '#sin-equipo-'.$solicitud->id,
                    default => '#individual-'.$solicitud->id,
                };
            @endphp

            <div class="sgp-resumen-con-accion">
                <p class="sgp-resumen-equipos">
                    {{ $carrera->nombre }}, periodo {{ $periodo->nombre }} · al {{ now()->format('d/m/Y H:i') }}
                </p>

                <div class="sgp-acciones-informe">
                    <div class="sgp-acciones-equipo">
                        <a href="{{ $equipos }}" class="sgp-boton-secundario">Ir a Equipos</a>

                        @if ($total > 0)
                            <a href="{{ route('staff.teams.download', $filtro) }}" class="sgp-primary-button">Descargar planilla (.csv)</a>
                        @endif
                    </div>

                    @if ($total > 0)
                        <p class="sgp-nota">Se descarga un archivo .csv, una fila por estudiante: ábrelo con Excel.</p>
                    @endif
                </div>
            </div>

            @if ($total === 0)
                <div class="sgp-detail-panel">
                    <p class="sgp-nota">
                        Todavía no hay estudiantes con la práctica aprobada en {{ $carrera->nombre }} para el periodo {{ $periodo->nombre }}.
                    </p>
                </div>
            @else
                <dl class="sgp-cifras-taller">
                    <div>
                        <dt>Estudiantes en el Taller</dt>
                        <dd>{{ $total }}</dd>
                    </div>
                    <div>
                        <dt>Secciones</dt>
                        <dd>{{ $conSeccion }}</dd>
                    </div>
                    <div>
                        <dt>Equipos</dt>
                        <dd>{{ $informe->grupos->count() }}</dd>
                        <dd class="sgp-cifra-detalle">{{ $plural($informe->confirmados()->count(), 'confirmado', 'confirmados') }}</dd>
                    </div>
                    <div>
                        <dt>En equipo</dt>
                        <dd>{{ $informe->enEquipo() }}</dd>
                    </div>
                    <div>
                        <dt>Individuales</dt>
                        <dd>{{ $informe->individuales->count() }}</dd>
                    </div>
                    <div @class(['sgp-cifra-alerta' => $informe->sinEquipo->isNotEmpty()])>
                        <dt>Sin equipo</dt>
                        <dd>{{ $informe->sinEquipo->count() }}</dd>
                    </div>
                    <div @class(['sgp-cifra-alerta' => $sinSeccion > 0])>
                        <dt>Sin sección</dt>
                        <dd>{{ $sinSeccion }}</dd>
                    </div>
                    <div>
                        <dt>Excepciones</dt>
                        <dd>{{ $excepciones->count() }}</dd>
                        <dd class="sgp-cifra-detalle">equipos de más de {{ $max }}</dd>
                    </div>
                </dl>

                {{-- Lo que falta para cerrar el Taller del periodo; cada punto abre su detalle. --}}
                @php
                    $pendientes = $informe->pendientes();
                    $excepcionesComoPendientes = $excepciones->map(fn ($grupo) => [
                        'texto' => "{$grupo->nombre}: {$grupo->integrantes->count()} integrantes, sobre el máximo de {$max}.",
                        'ayuda' => 'Coordinación o Dirección lo autorizaron marcando «Excepción». Si ya no corresponde, mueve a un integrante a otro equipo.',
                        'detalle' => [['texto' => $grupo->nombre.': '.InformeTaller::integrantes($grupo).'.', 'grupo' => $grupo, 'solicitud' => null]],
                    ])->all();
                @endphp

                <div class="sgp-detail-panel">
                    <h3>Por resolver</h3>

                    @if ($pendientes)
                        @include('equipos.partials.pendientes-informe', ['puntos' => $pendientes, 'prefijo' => 'pendiente'])
                        <p class="sgp-nota">
                            Toca <span class="sgp-simbolo-detalle" aria-hidden="true">+</span> para ver el detalle. Se resuelve en
                            <a href="{{ $equipos }}">«Equipos»</a>.
                        </p>
                    @else
                        <p class="sgp-nota">Nada: todos están en una sección y los equipos están confirmados.</p>
                    @endif

                    @if ($excepciones->isNotEmpty())
                        <h4 class="sgp-subtitulo-informe">Excepciones</h4>
                        @include('equipos.partials.pendientes-informe', ['puntos' => $excepcionesComoPendientes, 'prefijo' => 'excepcion'])
                    @endif
                </div>

                @foreach ($secciones as $seccion)
                    @php
                        $filas = $seccion['filas'];
                        $cuantosEquipos = $filas->pluck('grupo')->filter()->unique('id')->count();
                        $cuantosIndividuales = $filas->whereNull('grupo')->count();
                        $id = $seccion['seccion'] ?? 'sin-seccion';
                        $sinSeccionAqui = $seccion['seccion'] === null;
                    @endphp

                    <div class="sgp-detail-panel">
                        <div class="sgp-panel-encabezado">
                            <h3>{{ $sinSeccionAqui ? 'Sin sección' : 'Sección '.$seccion['seccion'] }}</h3>
                            <span class="sgp-nota">{{ $plural($filas->count(), 'estudiante', 'estudiantes') }}: {{ $plural($cuantosEquipos, 'equipo', 'equipos') }} y {{ $plural($cuantosIndividuales, 'individual', 'individuales') }}</span>
                        </div>

                        @if ($seccion['asignatura'])
                            <p class="sgp-nota">Asignatura: <strong>{{ $seccion['asignatura'] }}</strong></p>
                        @else
                            <p class="sgp-advertencia">
                                Todavía no tienen sección. Haz clic en el equipo (o en «Individual») para asignarla en
                                <a href="{{ $equipos }}">«Equipos»</a>.
                            </p>
                        @endif

                        <div class="sgp-table-container">
                            <table class="sgp-table">
                                <thead>
                                    <tr>
                                        <th>Equipo</th>
                                        <th>Estudiante</th>
                                        <th>RUT</th>
                                        <th>Correo</th>
                                        <th>Modalidad</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($filas as $fila)
                                        @php
                                            $solicitud = $fila['solicitud'];
                                        @endphp
                                        <tr>
                                            <td class="sgp-sin-salto">
                                                @if ($sinSeccionAqui)
                                                    {{-- Atajo: lleva al equipo o a la fila del estudiante en «Equipos», donde se asigna la sección. --}}
                                                    <a href="{{ $enEquipos($fila['grupo'], $solicitud) }}" title="Asignar la sección en Equipos">{{ $fila['grupo']?->nombre ?? 'Individual' }}</a>
                                                @else
                                                    {{ $fila['grupo']?->nombre ?? 'Individual' }}
                                                @endif
                                                @if ($fila['grupo'] && ! $fila['grupo']->estaConfirmado())
                                                    <span class="sgp-nota-celda">(en formación)</span>
                                                @endif
                                            </td>
                                            <td>{{ $solicitud->estudiante->usuario->nombre_completo }}</td>
                                            <td class="sgp-sin-salto">{{ $solicitud->estudiante->rut }}</td>
                                            <td>{{ $solicitud->estudiante->usuario->email }}</td>
                                            <td>{{ $solicitud->nombreDeModalidad() }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($seccion['seccion'] !== null)
                            <div class="sgp-correos-seccion" x-data="{ copiado: false, manual: false }">
                                <label for="correos-{{ $id }}">Correos de la sección {{ $seccion['seccion'] }}, separados por punto y coma</label>
                                <textarea id="correos-{{ $id }}" rows="2" readonly x-ref="correos">{{ InformeTaller::correos($filas) }}</textarea>
                                <div class="sgp-acciones-equipo">
                                    <button type="button" class="sgp-boton-secundario"
                                            x-on:click="$refs.correos.select(); navigator.clipboard
                                                ? navigator.clipboard.writeText($refs.correos.value).then(() => { copiado = true; manual = false }, () => manual = true)
                                                : manual = true">
                                        Copiar correos
                                    </button>
                                    <span class="sgp-nota" role="status" x-show="copiado" x-cloak>Copiados: pégalos donde agregues a los integrantes.</span>
                                    <span class="sgp-nota" role="status" x-show="manual" x-cloak>Quedaron seleccionados: cópialos con Ctrl+C.</span>
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach

                @if ($informe->sinEquipo->isNotEmpty())
                    <div class="sgp-detail-panel">
                        <h3>Clínica Tecnológica: sin equipo</h3>
                        <p class="sgp-advertencia">Todavía no están en un equipo ni tienen sección: ubícalos en <a href="{{ $equipos }}">«Equipos»</a>.</p>

                        <div class="sgp-table-container">
                            <table class="sgp-table">
                                <thead>
                                    <tr>
                                        <th>Estudiante</th>
                                        <th>RUT</th>
                                        <th>Correo</th>
                                        <th>Solicitud</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($informe->sinEquipo as $solicitud)
                                        <tr>
                                            <td>{{ $solicitud->estudiante->usuario->nombre_completo }}</td>
                                            <td class="sgp-sin-salto">{{ $solicitud->estudiante->rut }}</td>
                                            <td>{{ $solicitud->estudiante->usuario->email }}</td>
                                            <td class="sgp-sin-salto">
                                                <a href="{{ route('staff.practices.show', $solicitud) }}">N.º {{ $solicitud->folio }}</a>
                                                @if ($solicitud->esDeOficio())
                                                    <span class="sgp-marca-oficio" title="Inscrita de oficio por Coordinación desde la lista del Taller">de oficio</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif
            @endif
        @endif
    @endif

    <a href="{{ route('staff.teams.index', $periodo && $carrera ? ['periodo' => $periodo->id, 'carrera' => $carrera->id] : []) }}" class="sgp-back">← Volver a Equipos</a>

</x-app-layout>
