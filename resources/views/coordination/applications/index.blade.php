
<x-app-layout>

    <x-slot name="header">
        <h2>Gestión de solicitudes de práctica</h2>
    </x-slot>

    <div class="sgp-info">
        Consulta las solicitudes de práctica profesional,
        sus antecedentes y documentación adjunta.
    </div>

    <div class="sgp-detail-panel">

        <h3>Filtros de búsqueda</h3>

        <form method="GET"
              action="{{ route('coordinator.practices.index') }}"
              class="sgp-filters">

            <div>

                <label for="modality">Modalidad de práctica</label>

                <select name="modality" id="modality">

                    <option value="">Todas las modalidades</option>

                    @foreach ($modalities as $modality)

                        <option value="{{ $modality->codigo }}"
                            @selected(($filters['modality'] ?? '') === $modality->codigo)>

                            {{ $modality->nombre }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div>

                <label for="status">Estado de solicitud</label>

                <select name="status" id="status">

                    <option value="">Todos los estados</option>

                    @foreach ($statuses as $status)

                        <option value="{{ $status->codigo }}"
                            @selected(($filters['status'] ?? '') === $status->codigo)>

                            {{ $status->nombre }}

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
            Solicitudes registradas ({{ $applications->total() }})
        </h3>

        @if ($applications->isEmpty())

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

                        @foreach ($applications as $application)

                            <tr>

                                <td>#{{ $application->id }}</td>

                                <td>

                                    <strong>
                                        {{ $application->nombre_estudiante }}
                                    </strong>

                                    <div style="font-size:12px;color:#64748b;">
                                        {{ $application->rut_estudiante }}
                                    </div>

                                </td>

                                <td>{{ $application->carrera }}</td>

                                <td>
                                    {{ $application->modality->nombre }}
                                </td>

                                <td>
                                    {{ $application->fecha_envio?->format('d/m/Y') ?? 'Sin fecha' }}
                                </td>

                                <td>

                                    <span class="sgp-status {{ $application->status->codigo }}">
                                        {{ $application->status->nombre }}
                                    </span>

                                </td>

                                <td>

                                    <a href="{{ route('coordinator.practices.show', $application->id) }}">
                                        Revisar solicitud →
                                    </a>

                                </td>

                            </tr>

                        @endforeach

                    </tbody>

                </table>

            </div>

            <div style="margin-top:20px;">
                {{ $applications->links() }}
            </div>

        @endif

    </div>

    <a href="{{ route('coordinator.dashboard') }}"
       class="sgp-back">
        ← Volver al inicio
    </a>

</x-app-layout>
