<x-app-layout>

    <x-slot name="header">
        <h2>Mis solicitudes</h2>
    </x-slot>

    <div class="sgp-info">
        Consulta tus solicitudes de práctica profesional
        y revisa su estado actual.
    </div>

    @if ($applications->isEmpty())

        <div class="sgp-empty">

            <h3>No tienes solicitudes registradas</h3>

            <p class="mt-3 mb-4">
                Todavía no has realizado una inscripción
                de práctica profesional.
            </p>

            <a href="{{ route('student.practices.create') }}"
               class="sgp-back">
                Realizar inscripción →
            </a>

        </div>

    @else

        <div class="sgp-table-container">

            <table class="sgp-table">

                <thead>
                    <tr>
                        <th>N.º solicitud</th>
                        <th>Modalidad</th>
                        <th>Período académico</th>
                        <th>Fecha de envío</th>
                        <th>Estado actual</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>

                    @foreach ($applications as $application)

                        <tr>

                            <td>
                                #{{ $application->id }}
                            </td>

                            <td>
                                {{ $application->modality->nombre }}
                            </td>

                            <td>
                                {{ $application->periodo_academico }}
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

                                <a href="{{ route('student.practices.show', $application->id) }}">
                                    Ver detalle →
                                </a>

                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

        <div class="mt-6">
            {{ $applications->links() }}
        </div>

    @endif

    <a href="{{ route('student.dashboard') }}"
       class="sgp-back">
        ← Volver al inicio
    </a>

</x-app-layout>
