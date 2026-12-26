{{-- Equipos y secciones del Taller de Integración (RF_13). Ver App\Http\Controllers\TeamManagementController. --}}
@php
    use App\Actions\ConformarEquipos;
    use App\Models\GrupoTrabajo;
    use App\Models\Inscrito;

    $min = GrupoTrabajo::MIN_INTEGRANTES;
    $max = GrupoTrabajo::MAX_INTEGRANTES;
    $enFormacion = $grupos->reject(fn (GrupoTrabajo $grupo) => $grupo->estaConfirmado());
    $confirmados = $grupos->count() - $enFormacion->count();
@endphp

<x-app-layout>

    <x-slot name="header">
        <h2>Equipos y secciones del Taller</h2>
    </x-slot>

    <div class="sgp-info">
        Los estudiantes con la Clínica Tecnológica aprobada forman equipos de {{ $min }} a {{ $max }} integrantes de su
        carrera y periodo, hasta el cierre de la inscripción. Después, ubica tú a quienes quedaron sin equipo: uno por uno o
        con «Repartir automáticamente». Aquí también confirmas los equipos (ya no pueden salir ni sumarse otros), mueves
        integrantes y asignas la sección del Taller de Integración, también a quienes lo cursan en forma individual
        (convencional y convalidaciones). Para cambiar un equipo confirmado, reábrelo. Solo si un estudiante queda solo y
        ningún equipo tiene cupo, aparece «Excepción»: así entra a un equipo lleno como 4.º integrante, para que nadie curse
        solo. En el «Informe del Taller» ves quién está en cada sección y
        lo descargas como planilla. Con la «Lista del Taller» inscribes de oficio en la Clínica a quienes no hicieron
        solicitud (se marcan «de oficio»).
    </div>

    @if (session('equipos_resultado'))
        <div class="sgp-confirmation" role="status">
            <strong>{{ session('equipos_resultado') }}</strong>

            @if (session('equipos_avisos'))
                <ul class="sgp-avisos-reparto">
                    @foreach (session('equipos_avisos') as $aviso)
                        <li>{{ $aviso }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    @foreach (['equipo', 'destino'] as $campo)
        @error($campo)
            <div class="sgp-alerta-error" role="alert">{{ $message }}</div>
        @enderror
    @endforeach

    @if ($carreras->isEmpty())
        <div class="sgp-detail-panel">
            <p class="sgp-nota">No tienes carreras a cargo: no hay equipos que mostrar.</p>
        </div>
    @else
        <div class="sgp-detail-panel">
            <form method="GET" action="{{ route('staff.teams.index') }}" class="sgp-filters sgp-filters-tres" x-data>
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

        @if ($periodo)
            <div class="sgp-resumen-con-accion">
                <p class="sgp-resumen-equipos">
                    <strong>{{ $grupos->count() }} {{ $grupos->count() === 1 ? 'equipo' : 'equipos' }}</strong>
                    ({{ $confirmados }} {{ $confirmados === 1 ? 'confirmado' : 'confirmados' }})
                    · <strong>{{ $sinEquipo->count() }}</strong> {{ $sinEquipo->count() === 1 ? 'estudiante' : 'estudiantes' }} sin equipo
                    · <strong>{{ $individuales->count() }}</strong> en Taller individual
                    · {{ $carrera->nombre }}, periodo {{ $periodo->nombre }}
                </p>

                <div class="sgp-acciones-equipos">
                    <a href="{{ route('staff.teams.roster', ['periodo' => $periodo->id, 'carrera' => $carrera->id]) }}" class="sgp-boton-secundario">
                        Lista del Taller (sin solicitud)
                    </a>
                    <a href="{{ route('staff.teams.report', ['periodo' => $periodo->id, 'carrera' => $carrera->id]) }}" class="sgp-boton-secundario">
                        Informe del Taller →
                    </a>
                </div>
            </div>

            @unless ($vigente)
                <p class="sgp-advertencia sgp-advertencia-separada">
                    El periodo {{ $periodo->nombre }} terminó: sus equipos ya no cambian. Solo puedes ajustar la sección.
                </p>
            @endunless

            {{-- Una sección para todos los que todavía no tienen (equipos e individuales). --}}
            @php
                $sinSeccion = $informe->sinSeccion();
                $erroresTodos = $errors->getBag('seccion_todos');
            @endphp

            @if ($sinSeccion > 0)
                <div class="sgp-detail-panel">
                    <h3>Sección para quienes no tienen</h3>

                    <p class="sgp-nota">
                        {{ $sinSeccion === 1 ? '1 estudiante' : $sinSeccion.' estudiantes' }} en un equipo o en Taller individual
                        {{ $sinSeccion === 1 ? 'no tiene' : 'no tienen' }} sección. Si todos van a la misma, asígnala de una vez:
                        no cambia a quienes ya tienen una. Los estudiantes sin equipo toman la sección del equipo al que entren.
                    </p>

                    <form method="POST" action="{{ route('staff.teams.sections') }}" class="sgp-seccion-equipo">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="periodo" value="{{ $periodo->id }}">
                        <input type="hidden" name="carrera" value="{{ $carrera->id }}">
                        <label for="seccion-todos">Sección del Taller</label>
                        <input type="text" id="seccion-todos" name="seccion" maxlength="10" placeholder="Ej.: 51" required
                               value="{{ $erroresTodos->any() ? old('seccion') : '' }}">
                        <button type="submit" class="sgp-primary-button">Asignar a quienes no tienen</button>
                    </form>

                    @if ($erroresTodos->has('seccion'))
                        <p class="sgp-ventana-error">{{ $erroresTodos->first('seccion') }}</p>
                    @endif
                </div>
            @endif

            {{-- Estudiantes con la Clínica aprobada que todavía no están en un equipo. --}}
            @php
                $puedeRepartir = $vigente && $sinEquipo->isNotEmpty() && $periodo->permiteRepartirEquipos();
                $estudiantesEnPlazo = $periodo->equiposAbiertosAEstudiantes();
            @endphp

            <div class="sgp-detail-panel">
                <div class="sgp-panel-encabezado">
                    <h3>Estudiantes sin equipo</h3>

                    @if ($puedeRepartir)
                        <form method="POST" action="{{ route('staff.teams.distribute') }}">
                            @csrf
                            <input type="hidden" name="periodo" value="{{ $periodo->id }}">
                            <input type="hidden" name="carrera" value="{{ $carrera->id }}">
                            <button type="submit" class="sgp-primary-button">Repartir automáticamente</button>
                        </form>
                    @endif
                </div>

                @if ($vigente && $sinEquipo->isNotEmpty())
                    <p class="sgp-nota sgp-nota-reparto">
                        @if ($puedeRepartir)
                            @if ($estudiantesEnPlazo)
                                Demostración: la inscripción sigue abierta y los estudiantes todavía pueden unirse solos, pero
                                puedes repartir ahora.
                            @else
                                La inscripción cerró el {{ $periodo->cierre_inscripcion->format('d/m/Y') }}: estos estudiantes ya
                                no pueden unirse solos a un equipo.
                            @endif
                            «Repartir automáticamente» completa primero los equipos en formación a los que les faltan integrantes,
                            después los que tienen cupo, y con el resto forma equipos nuevos de {{ $max }} (o de {{ $min }}, para
                            que nadie quede solo). No toca los equipos confirmados. Revisa el resultado antes de confirmar.
                        @else
                            Los estudiantes pueden formar sus equipos {{ $periodo->plazoDeEquipos() ?? 'hasta el cierre de la inscripción' }}.
                            Después podrás repartir automáticamente a quienes sigan sin equipo.
                        @endif
                    </p>
                @endif

                @if ($sinEquipo->isEmpty())
                    <p class="sgp-nota">Todos los estudiantes con la Clínica Tecnológica aprobada están en un equipo.</p>
                @else
                    <div class="sgp-table-container">
                        <table class="sgp-table">
                            <thead>
                                <tr>
                                    <th>Estudiante</th>
                                    <th>RUT</th>
                                    <th>Solicitud</th>
                                    @if ($vigente)
                                        <th>Asignar a un equipo</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sinEquipo as $solicitud)
                                    <tr id="sin-equipo-{{ $solicitud->id }}">
                                        <td>{{ $solicitud->estudiante->usuario->nombre_completo }}</td>
                                        <td class="sgp-sin-salto">{{ $solicitud->estudiante->rut }}</td>
                                        <td>
                                            <a href="{{ route('staff.practices.show', $solicitud) }}">N.º {{ $solicitud->folio }}</a>
                                            @if ($solicitud->esDeOficio())
                                                <span class="sgp-marca-oficio" title="Inscrita de oficio por Coordinación desde la lista del Taller">de oficio</span>
                                            @endif
                                        </td>
                                        @if ($vigente)
                                            <td>
                                                @include('equipos.partials.elegir-equipo', [
                                                    'opciones' => $enFormacion,
                                                    'conSinEquipo' => false,
                                                    'conExcepcion' => ConformarEquipos::motivoSinExcepcion($solicitud, null, $grupos, $sinEquipo->count() - 1) === null,
                                                    'boton' => 'Asignar',
                                                ])
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @forelse ($grupos as $grupo)
                @php
                    $cantidad = $grupo->integrantes->count();
                    $editable = $vigente && ! $grupo->estaConfirmado();
                    $erroresSeccion = $errors->getBag('seccion_'.$grupo->id);
                    $seccion = $grupo->seccionComun();
                    $asignatura = Inscrito::asignatura($periodo, $seccion);
                @endphp

                <div class="sgp-detail-panel" id="equipo-{{ $grupo->id }}">
                    <div class="sgp-panel-encabezado">
                        <h3>{{ $grupo->nombre }}</h3>

                        <div class="sgp-acciones-equipo">
                            <span class="sgp-status equipo-{{ $grupo->estado }}">{{ $grupo->estadoTexto() }}</span>

                            @if ($vigente)
                                <form method="POST" action="{{ route($grupo->estaConfirmado() ? 'staff.teams.reopen' : 'staff.teams.confirm', $grupo) }}">
                                    @csrf
                                    <button type="submit" class="{{ $grupo->estaConfirmado() ? 'sgp-boton-secundario' : 'sgp-primary-button' }}">
                                        {{ $grupo->estaConfirmado() ? 'Reabrir' : 'Confirmar equipo' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <p class="sgp-nota">{{ $cantidad }} de {{ $max }} integrantes.</p>

                    @if ($cantidad < $min)
                        <p class="sgp-advertencia">Le {{ $min - $cantidad === 1 ? 'falta 1 integrante' : 'faltan '.($min - $cantidad).' integrantes' }} para el mínimo de {{ $min }}: no se puede confirmar.</p>
                    @elseif ($cantidad > $max)
                        <p class="sgp-advertencia">Excepción: {{ $cantidad }} integrantes, sobre el máximo de {{ $max }}.</p>
                    @endif

                    <div class="sgp-table-container">
                        <table class="sgp-table">
                            <thead>
                                <tr>
                                    <th>Estudiante</th>
                                    <th>RUT</th>
                                    <th>Solicitud</th>
                                    @if ($editable)
                                        <th>Cambiar de equipo</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($grupo->integrantes as $integrante)
                                    @php
                                        $solicitud = $integrante->solicitud;
                                    @endphp
                                    <tr>
                                        <td>{{ $solicitud->estudiante->usuario->nombre_completo }}</td>
                                        <td class="sgp-sin-salto">{{ $solicitud->estudiante->rut }}</td>
                                        <td>
                                            <a href="{{ route('staff.practices.show', $solicitud) }}">N.º {{ $solicitud->folio }}</a>
                                            @if ($solicitud->esDeOficio())
                                                <span class="sgp-marca-oficio" title="Inscrita de oficio por Coordinación desde la lista del Taller">de oficio</span>
                                            @endif
                                        </td>
                                        @if ($editable)
                                            <td>
                                                @include('equipos.partials.elegir-equipo', [
                                                    'opciones' => $enFormacion->reject(fn ($otro) => $otro->is($grupo)),
                                                    'conSinEquipo' => true,
                                                    'conExcepcion' => $cantidad === 1
                                                        && ConformarEquipos::motivoSinExcepcion($solicitud, $grupo, $grupos, $sinEquipo->count()) === null,
                                                    'boton' => 'Mover',
                                                ])
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <form method="POST" action="{{ route('staff.teams.section', $grupo) }}" class="sgp-seccion-equipo">
                        @csrf
                        @method('PUT')
                        <label for="seccion-{{ $grupo->id }}">Sección del Taller</label>
                        <input type="text" id="seccion-{{ $grupo->id }}" name="seccion" maxlength="10" placeholder="Ej.: 51"
                               value="{{ $erroresSeccion->any() ? old('seccion') : $seccion }}">
                        <button type="submit" class="sgp-boton-secundario">Guardar sección</button>
                    </form>

                    @if ($erroresSeccion->has('seccion'))
                        <p class="sgp-ventana-error">{{ $erroresSeccion->first('seccion') }}</p>
                    @endif

                    <p class="sgp-nota">
                        @if ($asignatura)
                            Asignatura: <strong>{{ $asignatura }}</strong>
                        @elseif ($grupo->integrantes->pluck('seccion')->filter()->isNotEmpty())
                            Sus integrantes tienen secciones distintas: guarda una para todo el equipo.
                        @else
                            Sin sección: se aplica a todos sus integrantes.
                        @endif
                    </p>
                </div>
            @empty
                <div class="sgp-detail-panel">
                    <p class="sgp-nota">Todavía no hay equipos en {{ $carrera->nombre }} para el periodo {{ $periodo->nombre }}.</p>
                </div>
            @endforelse

            {{-- HU-01 E2 y HU-02 E2: convencional y convalidaciones aprobadas cursan el Taller sin equipo. --}}
            <div class="sgp-detail-panel">
                <h3>Taller individual</h3>

                @if ($individuales->isEmpty())
                    <p class="sgp-nota">
                        No hay estudiantes con la práctica convencional o una convalidación aprobada en {{ $carrera->nombre }}
                        para el periodo {{ $periodo->nombre }}.
                    </p>
                @else
                    <p class="sgp-nota">
                        Estudiantes con la práctica convencional o una convalidación aprobada: cursan el Taller de Integración sin
                        equipo. Asígnales su sección.
                    </p>

                    <div class="sgp-table-container">
                        <table class="sgp-table">
                            <thead>
                                <tr>
                                    <th>Estudiante</th>
                                    <th>RUT</th>
                                    <th>Modalidad</th>
                                    <th>Solicitud</th>
                                    <th>Sección del Taller</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($individuales as $solicitud)
                                    @php
                                        $erroresSeccion = $errors->getBag('seccion_solicitud_'.$solicitud->id);
                                    @endphp
                                    <tr id="individual-{{ $solicitud->id }}">
                                        <td>{{ $solicitud->estudiante->usuario->nombre_completo }}</td>
                                        <td class="sgp-sin-salto">{{ $solicitud->estudiante->rut }}</td>
                                        <td>{{ $solicitud->modalidad->nombre }}</td>
                                        <td class="sgp-sin-salto"><a href="{{ route('staff.practices.show', $solicitud) }}">N.º {{ $solicitud->folio }}</a></td>
                                        <td>
                                            <form method="POST" action="{{ route('staff.teams.individual-section', $solicitud) }}" class="sgp-seccion-individual">
                                                @csrf
                                                @method('PUT')
                                                <input type="text" id="seccion-solicitud-{{ $solicitud->id }}" name="seccion" maxlength="10" placeholder="Ej.: 51"
                                                       aria-label="Sección de {{ $solicitud->estudiante->usuario->nombre_completo }}"
                                                       value="{{ $erroresSeccion->any() ? old('seccion') : $solicitud->inscrito?->seccion }}">
                                                <button type="submit" class="sgp-boton-secundario">Guardar</button>
                                            </form>

                                            @if ($erroresSeccion->has('seccion'))
                                                <p class="sgp-ventana-error">{{ $erroresSeccion->first('seccion') }}</p>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    @endif

    <a href="{{ route('staff.dashboard') }}" class="sgp-back">← Volver al inicio</a>

</x-app-layout>
