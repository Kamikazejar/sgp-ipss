
<x-app-layout>

    <x-slot name="header">
        <h2>Gestión de solicitudes de práctica</h2>
    </x-slot>

    <div class="sgp-info">
        Solicitudes de práctica de los estudiantes de las carreras a tu cargo,
        con sus antecedentes y documentación adjunta.
    </div>

    <div class="sgp-detail-panel">

        <h3>Filtros de búsqueda</h3>

        <form method="GET"
              action="{{ route('coordinator.practices.index') }}"
              class="sgp-filters">

            <div>

                <label for="modalidad">Modalidad de práctica</label>

                <select name="modalidad" id="modalidad">

                    <option value="">Todas las modalidades</option>

                    @foreach ($modalidades as $modalidad)

                        <option value="{{ $modalidad->codigo }}"
                            @selected(($filtros['modalidad'] ?? '') === $modalidad->codigo)>

                            {{ $modalidad->nombre }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div>

                <label for="estado">Estado de solicitud</label>

                <select name="estado" id="estado">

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
                    Filtrar
                </button>

                <a href="{{ route('coordinator.practices.index') }}"
                   class="sgp-clear-filter">
                    Limpiar
                </a>

            </div>

        </form>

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
                                </td>

                                <td>
                                    {{ $solicitud->created_at->format('d/m/Y') }}
                                </td>

                                <td>

                                    <span class="sgp-status {{ $solicitud->estado_actual?->codigo }}">
                                        {{ $solicitud->estado_actual?->nombre }}
                                    </span>

                                </td>

                                <td>

                                    <a href="{{ route('coordinator.practices.show', $solicitud) }}">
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

    <a href="{{ route('coordinator.dashboard') }}"
       class="sgp-back">
        ← Volver al inicio
    </a>

</x-app-layout>
