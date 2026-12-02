
<x-app-layout>

    <x-slot name="header">
        <h2>{{ $title }}</h2>
    </x-slot>

    <div class="sgp-info">
        Bienvenido al Sistema de Gestión de Prácticas Profesionales.
    </div>

    <div style="margin-bottom: 28px;">
        <h2 style="font-size: 23px; font-weight: 700;">
            Hola, {{ auth()->user()->nombre }}
        </h2>

        <p style="margin-top: 8px; color: var(--sgp-muted);">
            {{ $description }}
        </p>
    </div>

    <div class="sgp-grid">

        @if (request()->routeIs('student.dashboard'))

            <a href="{{ route('student.practices.create') }}"
               class="sgp-card">

                <h3>› Nueva inscripción de práctica</h3>

                <p>
                    Selecciona tu modalidad e inicia el proceso
                    de inscripción de práctica profesional.
                </p>

                <span class="sgp-card-action">
                    Iniciar inscripción →
                </span>

            </a>

            <a href="{{ route('student.practices.index') }}"
               class="sgp-card">

                <h3>› Mis solicitudes</h3>

                <p>
                    Consulta el estado de tus solicitudes,
                    documentación y antecedentes registrados.
                </p>

                <span class="sgp-card-action">
                    Consultar solicitudes →
                </span>

            </a>

        @elseif (request()->routeIs('coordinator.dashboard'))

            <a href="{{ route('coordinator.practices.index') }}"
               class="sgp-card">

                <h3>› Solicitudes recibidas</h3>

                <p>
                    Consulta las solicitudes de los estudiantes,
                    sus estados y antecedentes registrados.
                </p>

                <span class="sgp-card-action">
                    Gestionar solicitudes →
                </span>

            </a>

            <a href="{{ route('coordinator.practices.index', ['estado' => 'pendiente_validacion']) }}"
               class="sgp-card">

                <h3>› Revisión documental</h3>

                <p>
                    Consulta los antecedentes y documentos PDF
                    de las solicitudes pendientes de validación.
                </p>

                <span class="sgp-card-action">
                    Revisar documentos →
                </span>

            </a>

        @elseif (request()->routeIs('director.dashboard'))

            <div class="sgp-card">

                <h3>› Solicitudes pendientes de resolución</h3>

                <p>
                    Revisa las solicitudes derivadas por
                    coordinación académica.
                </p>

                <span class="sgp-card-action"
                      style="color: var(--sgp-muted);">
                    Módulo en desarrollo
                </span>

            </div>

            <div class="sgp-card">

                <h3>› Resoluciones de práctica</h3>

                <p>
                    Consulta las solicitudes aprobadas
                    y rechazadas por dirección de carrera.
                </p>

                <span class="sgp-card-action"
                      style="color: var(--sgp-muted);">
                    Módulo en desarrollo
                </span>

            </div>

        @endif

    </div>

</x-app-layout>
