
<x-app-layout>

    <x-slot name="header">
        <h2>Gestión de solicitudes de práctica</h2>
    </x-slot>

    <div class="sgp-info">
        Solicitudes de práctica de los estudiantes de
        {{ auth()->user()->esAdministrador() ? 'todas las carreras' : 'las carreras a tu cargo' }},
        con sus antecedentes y documentación adjunta.
    </div>

    <div class="sgp-detail-panel">

        <h3>Filtros de búsqueda</h3>

        {{-- Las listas filtran apenas se elige una opción; la búsqueda, con Enter o "Buscar". --}}
        <form method="GET"
              action="{{ route('staff.practices.index') }}"
              class="sgp-filters"
              x-data>

            <div class="sgp-filter-search">

                <label for="buscar">Buscar solicitud</label>

                <input type="search"
                       name="buscar"
                       id="buscar"
                       value="{{ $filtros['buscar'] ?? '' }}"
                       maxlength="100"
                       placeholder="N.º de solicitud, RUT o nombre del estudiante">

            </div>

            <div>

                <label for="modalidad">Modalidad de práctica</label>

                <select name="modalidad" id="modalidad" x-on:change="$el.form.submit()">

                    <option value="">Todas las modalidades</option>

                    @foreach ($modalidades as $modalidad)

                        <option value="{{ $modalidad->codigo }}"
                            @selected(($filtros['modalidad'] ?? '') === $modalidad->codigo)>

                            {{ $modalidad->nombre }}

                        </option>

                        {{-- Las inscritas de oficio (lista del Taller, HU-05) son de la Clínica: van justo debajo. --}}
                        @if ($modalidad->tallerEsGrupal())
                            <option value="{{ $filtroDeOficio }}" @selected(($filtros['modalidad'] ?? '') === $filtroDeOficio)>
                                Clínica Tecnológica · solo las inscritas de oficio
                            </option>
                        @endif

                    @endforeach

                </select>

            </div>

            <div>

                <label for="estado">Estado de solicitud</label>

                <select name="estado" id="estado" x-on:change="$el.form.submit()">

                    <option value="">Todos los estados</option>

                    @foreach ($estados as $estado)

                        <option value="{{ $estado->codigo }}"
                            @selected(($filtros['estado'] ?? '') === $estado->codigo)>

                            {{ $estado->nombre }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div class="sgp-filter-actions">

                <button type="submit" class="sgp-primary-button">
                    Buscar
                </button>

                <a href="{{ route('staff.practices.index') }}"
                   class="sgp-clear-filter">
                    Limpiar
                </a>

            </div>

        </form>

        @foreach ($erroresFiltros as $mensaje)
            <p class="sgp-ventana-error" role="alert">{{ $mensaje }} Se muestran las solicitudes sin ese filtro.</p>
        @endforeach

    </div>

    <div class="sgp-detail-panel">

        <h3>
            Solicitudes registradas ({{ $solicitudes->total() }})
        </h3>

        @if ($solicitudes->isEmpty())

            <p>No se encontraron solicitudes con los filtros seleccionados.</p>

        @else

            <div class="sgp-table-container">

                <table class="sgp-table">

                    <thead>

                        <tr>
                            <th>N.º</th>
                            <th>Estudiante</th>
                            <th>Carrera</th>
                            <th>Modalidad</th>
                            <th>Fecha de envío</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                        @foreach ($solicitudes as $solicitud)

                            <tr>

                                <td>{{ $solicitud->folio }}</td>

                                <td>

                                    <strong>
                                        {{ $solicitud->estudiante->usuario->nombre_completo }}
                                    </strong>

                                    <div style="font-size:12px;color:#64748b;">
                                        {{ $solicitud->estudiante->rut }}
                                    </div>

                                </td>

                                <td>{{ $solicitud->estudiante->carrera->nombre }}</td>

                                <td>
                                    {{ $solicitud->modalidad->nombre }}

                                    @if ($solicitud->esDeOficio())
                                        <span class="sgp-marca-oficio" title="Inscrita de oficio por Coordinación desde la lista del Taller">de oficio</span>
                                    @endif
                                </td>

                                <td>
                                    {{ $solicitud->created_at->format('d/m/Y') }}
                                </td>

                                <td>

                                    <span class="sgp-status {{ $solicitud->estado_actual?->codigo }}">
                                        {{ $solicitud->estado_actual?->nombre }}
                                    </span>

                                    @if ($solicitud->tieneRespuestaPorRevisar())
                                        <span class="sgp-respondida">Respondida por el estudiante</span>
                                    @endif

                                </td>

                                <td>

                                    <a href="{{ route('staff.practices.show', $solicitud) }}">
                                        Revisar solicitud →
                                    </a>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

            <div style="margin-top:20px;">
                {{ $solicitudes->links() }}
            </div>

        @endif

    </div>

    <a href="{{ route('staff.dashboard') }}"
       class="sgp-back">
        ← Volver al inicio
    </a>

</x-app-layout>
